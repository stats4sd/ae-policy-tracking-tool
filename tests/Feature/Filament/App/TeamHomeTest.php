<?php

use App\Enums\ImportQuotationStatus;
use App\Filament\App\Pages\TeamHome;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\Import;
use App\Models\ImportDocument;
use App\Models\ImportQuotation;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Score;
use App\Models\User;
use App\Support\Dashboard\TeamProgress;
use Filament\Facades\Filament;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->assessment = Assessment::factory()->create(['year' => 2025]);
    $this->assessment->members()->attach($this->user->id);

    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->assessment);

    Recommendation::factory()->create(['id' => 1]);
});

/**
 * An extract of the given assessment's document, linked to a priority action without a score unless one is given.
 *
 * @param  array<string, mixed>  $state
 */
function teamHomeExtract(PolicyDocument $document, PriorityAction $priorityAction, array $state, ?int $scoreId = null): Extract
{
    $extract = Extract::factory()->create(['policy_document_id' => $document->id, ...$state]);
    $extract->priorityActions()->attach($priorityAction->id, ['score_id' => $scoreId]);

    return $extract;
}

describe('TeamHome page', function () {

    it('renders for an assessment without documents or extracts', function () {
        livewire(TeamHome::class)
            ->assertSuccessful()
            ->assertSee($this->assessment->title)
            ->assertSee($this->assessment->status->getLabel())
            ->assertSee('No documents yet')
            ->assertSee('There are no extracts yet')
            ->assertSee('No policy documents yet')
            ->assertDontSee('Clear the import review queue')
            ->assertViewHas('steps', fn (array $steps) => collect($steps)->pluck('state', 'key')->all() === [
                'documents' => 'current',
                'verify' => 'todo',
                'score' => 'todo',
                'statements' => 'todo',
                'recommended_actions' => 'todo',
            ]);
    });

    it('counts the extracts to review and the unscored quotations of this assessment only', function () {
        $document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
        $first = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'recommendation_id' => 1, 'code' => '1.1']);
        $second = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'recommendation_id' => 1, 'code' => '1.2']);
        $score = Score::factory()->create();

        teamHomeExtract($document, $first, ['automatic' => true, 'verified' => false]);
        teamHomeExtract($document, $second, ['automatic' => true, 'verified' => false]);
        teamHomeExtract($document, $second, ['automatic' => true, 'verified' => false]);
        teamHomeExtract($document, $second, ['automatic' => true, 'verified' => true]);
        teamHomeExtract($document, $second, ['automatic' => false, 'verified' => false]);
        teamHomeExtract($document, $second, ['automatic' => true, 'verified' => true], $score->id);
        teamHomeExtract($document, $second, ['automatic' => true, 'verified' => false])->delete();
        teamHomeExtract($document, $second, ['automatic' => true, 'verified' => true])->delete();

        $otherAssessment = Assessment::factory()->create();
        $otherDocument = PolicyDocument::factory()->create(['assessment_id' => $otherAssessment->id]);
        $otherAction = PriorityAction::factory()->create(['assessment_id' => $otherAssessment->id, 'recommendation_id' => 1, 'code' => '1.1']);
        teamHomeExtract($otherDocument, $otherAction, ['automatic' => true, 'verified' => false]);
        teamHomeExtract($otherDocument, $otherAction, ['automatic' => true, 'verified' => true]);

        $progress = TeamProgress::for($this->assessment);

        expect($progress->counts())
            ->to_review->toBe(3)
            ->verified->toBe(3)
            ->unscored->toBe(2)
            ->scored->toBe(1)
            ->missing_statements->toBe(1);

        expect($progress->byPriorityAction()->map(fn (array $row) => [$row['code'], $row['to_review'], $row['unscored']])->all())
            ->toBe([['1.2', 2, 2], ['1.1', 1, 0]]);

        livewire(TeamHome::class)
            ->assertSuccessful()
            ->assertSee('3 to review, 3 verified')
            ->assertSee('2 of 3 not scored');
    });

    it('shows the import review step only for quotations that still need review', function () {
        $import = Import::factory()->create(['assessment_id' => $this->assessment->id]);
        $importDocument = ImportDocument::factory()->create(['import_id' => $import->id]);
        ImportQuotation::factory()->count(2)->create(['import_document_id' => $importDocument->id, 'status' => ImportQuotationStatus::NeedsReview]);
        ImportQuotation::factory()->create(['import_document_id' => $importDocument->id, 'status' => ImportQuotationStatus::Resolved]);

        $otherDocument = ImportDocument::factory()->create();
        ImportQuotation::factory()->create(['import_document_id' => $otherDocument->id, 'status' => ImportQuotationStatus::NeedsReview]);

        expect(TeamProgress::for($this->assessment)->counts())
            ->has_imports->toBeTrue()
            ->import_review->toBe(2);

        livewire(TeamHome::class)
            ->assertSee('Clear the import review queue')
            ->assertSee('2 imported quotations to review');
    });

    it('counts documents without a year instead of drawing them', function () {
        PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id, 'short_title' => 'Seed Act', 'year' => 2012, 'end_year' => 2020]);
        PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id, 'short_title' => 'Water Policy', 'year' => 1999, 'end_year' => null]);
        PolicyDocument::factory()->count(2)->create(['assessment_id' => $this->assessment->id, 'short_title' => 'Undated Strategy', 'year' => null]);

        $timeline = TeamProgress::for($this->assessment)->timeline();

        expect($timeline['from'])->toBe(1990)
            ->and($timeline['assessment_year'])->toBe(2025)
            ->and($timeline['without_year'])->toBe(2)
            ->and(collect($timeline['documents'])->map(fn (array $document) => [$document['title'], $document['expired']])->all())
            ->toBe([['Water Policy', false], ['Seed Act', true]]);

        livewire(TeamHome::class)
            ->assertSee('2 documents have no year recorded')
            ->assertSee('Seed Act')
            ->assertDontSee('Undated Strategy');
    });

});
