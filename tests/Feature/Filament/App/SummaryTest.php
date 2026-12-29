<?php

use App\Enums\OpeningType;
use App\Filament\App\Pages\Summary;
use App\Models\Assessment;
use App\Models\PolicyDocument;
use App\Models\RecommendedAction;
use App\Models\User;
use App\Support\Dashboard\AssessmentSummary;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;
use Tests\Support\ScoredEvidence;

beforeEach(function () {
    ScoredEvidence::scale();

    $this->user = User::factory()->create();
    $this->assessment = Assessment::factory()->create();
    $this->assessment->members()->attach($this->user->id);
    $this->document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id, 'short_title' => 'Soil Policy']);

    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->assessment);
});

it('says so when there are no verified quotations yet', function () {
    livewire(Summary::class)
        ->assertSuccessful()
        ->assertSee('There are no verified quotations yet')
        ->assertDontSee('OPENINGS IN THE EVIDENCE');
});

it('shows the recommendation scores and the openings found in the evidence', function () {
    $action = ScoredEvidence::priorityAction($this->assessment, '3.3');
    ScoredEvidence::quotations($this->document, $action, [4, 5, -4]);

    livewire(Summary::class)
        ->assertSuccessful()
        ->assertViewHas('summary', fn (AssessmentSummary $summary) => $summary->index() === 0.2
            && $summary->profileOf($summary->recommendations()[3])->score() === 1)
        ->assertSee('1 regressive quotation in 1 document');
});

it('shows the regressive quotations of a priority action selected from a perverse incentive opening', function () {
    $action = ScoredEvidence::priorityAction($this->assessment, '3.3');
    [$supportive, $regressive] = ScoredEvidence::quotations($this->document, $action, [2, -3]);
    $supportive->update(['extract' => 'Farmers will be supported to diversify.']);
    $regressive->update(['extract' => 'Only certified seed may be sold.']);

    livewire(Summary::class)
        ->call('selectPa', '3.3', OpeningType::PerverseIncentive->value)
        ->assertSet('evidence', OpeningType::PerverseIncentive)
        ->assertSee('Only certified seed may be sold.')
        ->assertDontSee('Farmers will be supported to diversify.')
        ->call('showEvidence', OpeningType::Commitment->value)
        ->assertSee('Farmers will be supported to diversify.');
});

it('opens when the address names a kind of evidence that does not exist', function () {
    Livewire::withQueryParams(['evidence' => 'nonsense'])
        ->test(Summary::class)
        ->assertSuccessful()
        ->assertSet('evidence', OpeningType::PerverseIncentive);
});

describe('recommended actions', function () {
    it('adds one, starting from an entry point', function () {
        $action = ScoredEvidence::priorityAction($this->assessment, '3.3');

        livewire(Summary::class)
            ->mountAction('addRecommended', ['opening_type' => 'perverse_incentive', 'title' => 'Draft wording', 'priority_action_id' => $action->id])
            ->assertSchemaStateSet(['opening_type' => 'perverse_incentive', 'title' => 'Draft wording', 'priority_action_id' => $action->id])
            ->fillForm(['title' => 'Redirect the fertiliser subsidy'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $created = $this->assessment->recommendedActions()->sole();

        expect($created->title)->toBe('Redirect the fertiliser subsidy')
            ->and($created->opening_type)->toBe(OpeningType::PerverseIncentive)
            ->and($created->priority_action_id)->toBe($action->id);
    });

    it('needs a kind of opening and a title', function () {
        livewire(Summary::class)
            ->callAction('addRecommended', ['opening_type' => null, 'title' => null])
            ->assertHasFormErrors(['opening_type' => 'required', 'title' => 'required']);
    });

    it('shows them on the summary in the order the team set', function () {
        $first = RecommendedAction::factory()->create(['assessment_id' => $this->assessment->id, 'title' => 'First action', 'sort_order' => 1]);
        $second = RecommendedAction::factory()->create(['assessment_id' => $this->assessment->id, 'title' => 'Second action', 'sort_order' => 2]);

        livewire(Summary::class)
            ->assertSeeInOrder(['First action', 'Second action'])
            ->call('moveInList', $second->id, 'up')
            ->assertSeeInOrder(['Second action', 'First action']);
    });

    it('cannot edit or delete those of another assessment', function () {
        $foreign = RecommendedAction::factory()->create(['title' => 'Not ours']);

        livewire(Summary::class)->assertDontSee('Not ours');

        expect(fn () => livewire(Summary::class)->callAction('deleteRecommended', arguments: ['id' => $foreign->id]))
            ->toThrow(ModelNotFoundException::class);

        expect($foreign->fresh())->not->toBeNull();
    });

    it('edits and deletes its own', function () {
        $own = RecommendedAction::factory()->create(['assessment_id' => $this->assessment->id, 'title' => 'Old wording']);

        livewire(Summary::class)
            ->callAction('editRecommended', ['title' => 'New wording'], ['id' => $own->id])
            ->assertHasNoFormErrors();

        expect($own->fresh()->title)->toBe('New wording');

        livewire(Summary::class)->callAction('deleteRecommended', arguments: ['id' => $own->id]);

        expect($own->fresh())->toBeNull();
    });
});
