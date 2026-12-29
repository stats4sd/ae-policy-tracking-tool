<?php

use App\Exports\AssessmentDataExport\AssessmentExport;
use App\Exports\DocumentSummaryExport\DocumentSummaryExport;
use App\Exports\ExtractByRecommendationExport;
use App\Filament\App\Resources\Extracts\Pages\ListExtracts;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\Language;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\SearchTerm;
use App\Models\User;
use Filament\Facades\Filament;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/*
 * Old data from before pages and document languages existed. Real databases still hold it: extracts without a page
 * number and documents without a language. Pages and exports must cope with it instead of failing.
 */
beforeEach(function () {
    Recommendation::factory()->create(['id' => 1]);

    $this->user = User::factory()->create();
    $this->assessment = Assessment::factory()->create();
    $this->assessment->members()->attach($this->user->id);

    $this->priorityAction = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'code' => '1.1']);
    $this->document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id, 'language_id' => null]);

    // An old extract: no page number, linked to a priority action, found by a search term.
    $this->legacy = Extract::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => null]);
    $this->legacy->priorityActions()->attach($this->priorityAction->id);
    $this->term = SearchTerm::factory()->create(['assessment_id' => $this->assessment->id, 'priority_action_id' => $this->priorityAction->id]);
    $this->legacy->searchTerms()->attach($this->term->id);

    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->assessment);
});

describe('Extract without a page number', function () {

    it('has no end page and an empty page range', function () {
        expect($this->legacy->end_page)->toBeNull()
            ->and($this->legacy->page_range)->toBe('');
    });

    it('is listed on the Review Extracts page', function () {
        livewire(ListExtracts::class, ['tab' => $this->priorityAction->id])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$this->legacy]);
    });

    it('can be exported', function (string $export) {
        $content = Excel::raw(new $export($this->assessment), ExcelFormat::XLSX);

        expect($content)->not->toBeEmpty();
    })->with([
        'assessment data' => AssessmentExport::class,
        'by recommendation' => ExtractByRecommendationExport::class,
        'document summary' => DocumentSummaryExport::class,
    ]);
});

describe('Policy document without a language', function () {

    it('still returns its extracts and their search terms', function () {
        $this->assessment->update(['language_id' => Language::factory()->create(['id' => 'en'])->id]);
        $this->term->setTranslations('phrase', ['en' => 'farmer', 'fr' => 'agriculteur'])->save();

        $response = $this->getJson("/policy-documents/{$this->document->id}/extracts")->assertOk();

        // The assessment's language is used when the document has none.
        expect($response->json('0.search_terms.0.phrase'))->toBe('farmer');
    });
});
