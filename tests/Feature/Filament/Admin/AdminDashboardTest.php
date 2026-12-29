<?php

use App\Enums\AssessmentStatus;
use App\Enums\ScoreGroup;
use App\Filament\Admin\Pages\AdminDashboard;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\RecommendedAction;
use App\Models\Score;
use App\Models\User;
use App\Support\Dashboard\Portfolio;
use Filament\Facades\Filament;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * Give the assessment one verified quotation under the recommendation, with the given score.
 */
function scoredQuotation(Assessment $assessment, int $recommendationId, int $score, ScoreGroup $group = ScoreGroup::Alignment): Extract
{
    Recommendation::query()->firstWhere('id', $recommendationId) ?? Recommendation::factory()->create(['id' => $recommendationId]);

    $priorityAction = PriorityAction::factory()->create([
        'assessment_id' => $assessment->id,
        'recommendation_id' => $recommendationId,
        'code' => $recommendationId.'.'.fake()->unique()->numberBetween(1, 9999),
    ]);
    $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
    $extract = Extract::factory()->verified()->create(['policy_document_id' => $document->id]);

    $extract->priorityActions()->attach($priorityAction->id, [
        'score_id' => Score::factory()->create(['score' => $score, 'group' => $group])->id,
    ]);

    return $extract;
}

it('renders with empty states when there are no assessments', function () {
    livewire(AdminDashboard::class)
        ->assertSuccessful()
        ->assertSee('There are no assessments yet.')
        ->assertSee('Nothing needs attention.');
});

it('shows the recommendation scores and the index of an assessment with evidence', function () {
    Recommendation::factory()->create(['id' => 1]);
    Recommendation::factory()->create(['id' => 2]);
    $assessment = Assessment::factory()->create(['title' => 'Kenya 2026']);

    scoredQuotation($assessment, recommendationId: 1, score: 3);
    scoredQuotation($assessment, recommendationId: 1, score: -1, group: ScoreGroup::PerverseIncentive);

    $row = Portfolio::make()->rows()->sole();

    expect($row['recommendations'][1]['score'])->toBe(2)
        ->and($row['recommendations'][2]['score'])->toBeNull()
        ->and($row['index'])->toBe(1.0)
        ->and($row['documents'])->toBe(2)
        ->and($row['quotations'])->toBe(2)
        ->and($row['priority_actions_with_evidence'])->toBe(2)
        ->and($row['priority_actions'])->toBe(2);

    livewire(AdminDashboard::class)
        ->assertSuccessful()
        ->assertSee('Kenya 2026')
        ->assertSee('1.0');
});

it('compares assessments by recommendation and leaves dropped assessments out', function () {
    $low = Assessment::factory()->create();
    $high = Assessment::factory()->create();
    $dropped = Assessment::factory()->create();
    $dropped->update(['status' => AssessmentStatus::Dropped]);

    scoredQuotation($low, recommendationId: 1, score: 1);
    scoredQuotation($low, recommendationId: 1, score: -2, group: ScoreGroup::PerverseIncentive);
    scoredQuotation($high, recommendationId: 1, score: 4);
    scoredQuotation($dropped, recommendationId: 1, score: 2);

    $recommendation = Portfolio::make()->byRecommendation()[1];

    expect($recommendation['assessments'])->toBe(2)
        ->and($recommendation['with_evidence'])->toBe(2)
        ->and($recommendation['lowest'])->toBe(-1)
        ->and($recommendation['median'])->toBe(1.5)
        ->and($recommendation['highest'])->toBe(4)
        ->and($recommendation['with_regressive'])->toBe(1)
        ->and($recommendation['profile']->scored())->toBe(3);
});

it('filters the assessments by status', function () {
    Assessment::factory()->create(['title' => 'Still working']);
    Assessment::factory()->create(['title' => 'All done'])->update(['status' => AssessmentStatus::Finalised]);
    RecommendedAction::factory()->create(['assessment_id' => Assessment::query()->firstWhere('title', 'All done')->id]);

    livewire(AdminDashboard::class)
        ->assertSee(['Still working', 'All done'])
        ->set('status', AssessmentStatus::Finalised->value)
        ->assertSee('All done')
        ->assertDontSee('Still working');
});

it('flags an in progress assessment as stalled once it has had no activity for the threshold', function () {
    $assessment = Assessment::factory()->create();
    PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);

    $this->travel(Portfolio::STALLED_AFTER_DAYS - 1)->days();
    expect(Portfolio::make()->signals()->where('rule', 'stalled'))->toBeEmpty();

    $this->travel(1)->days();
    expect(Portfolio::make()->signals()->where('rule', 'stalled')->pluck('assessment_id')->all())->toBe([$assessment->id]);

    Extract::factory()->create(['policy_document_id' => $assessment->policyDocuments()->sole()->id]);
    expect(Portfolio::make()->signals()->where('rule', 'stalled'))->toBeEmpty();
});

it('does not flag a finalised assessment as stalled, but flags it when it has no recommended actions', function () {
    $assessment = Assessment::factory()->create();
    $assessment->update(['status' => AssessmentStatus::Finalised]);

    $this->travel(Portfolio::STALLED_AFTER_DAYS + 1)->days();

    expect(Portfolio::make()->signals()->pluck('rule')->all())->toBe(['no_recommended_actions']);

    RecommendedAction::factory()->create(['assessment_id' => $assessment->id]);

    expect(Portfolio::make()->signals())->toBeEmpty();
});

it('does not list soft-deleted assessments', function () {
    Assessment::factory()->create(['title' => 'Kept assessment']);
    Assessment::factory()->create(['title' => 'Deleted assessment'])->delete();

    expect(Portfolio::make()->stats()['assessments'])->toBe(1);

    livewire(AdminDashboard::class)
        ->assertSee('Kept assessment')
        ->assertDontSee('Deleted assessment');
});
