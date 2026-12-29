<?php

use App\Enums\ImportStatus;
use App\Imports\ImportParseRunner;
use App\Imports\ImportStager;
use App\Imports\ProjectParserRegistry;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\ImportDocument;
use App\Models\ImportDocumentPage;
use App\Models\ImportQuotation;
use Illuminate\Support\Facades\DB;

/**
 * Acceptance numbers for the real Kenya project written to the staging tables (spec sections 3 and 12). Runs only
 * where the large file exists. Set KENYA_ATLASTI to use another copy.
 */
it('stages the Kenya project with the numbers in the spec', function () {
    $path = getenv('KENYA_ATLASTI') ?: base_path('documents/Kenya 2026/Kenya_Policy Analysis_V3 (Beatrice Adoyo (2) 2026-10-05).atlasti');
    is_file($path) || $this->markTestSkipped('The Kenya project file is not available.');

    $import = Import::factory()->create(['stored_path' => $path, 'content_hash' => null, 'source_project_id' => null, 'source_version' => null]);
    $import = app(ImportParseRunner::class)->run($import);
    $r = $import->report;

    expect($import->status)->toBe(ImportStatus::AwaitingMapping)->and($import->error)->toBeNull()
        ->and(ImportDocument::count())->toBe(86)
        ->and(ImportDocument::where('include', true)->count())->toBe(85)
        ->and(ImportDocument::whereNotNull('duplicate_of_id')->count())->toBe(1)
        ->and((int) ImportDocument::sum('page_count'))->toBe(6032)
        ->and(ImportDocumentPage::count())->toBe(5975)
        ->and(ImportCode::count())->toBe(29)
        // The duplicate PDF has 9 coded quotations. 4 repeat one on the kept document and are merged into it, with their 8 codings.
        ->and((int) ImportCode::sum('quotation_count'))->toBe(5645)
        ->and(ImportQuotation::count())->toBe(2674)
        ->and(ImportQuotation::whereIn('import_document_id', ImportDocument::whereNotNull('duplicate_of_id')->select('id'))->count())->toBe(0)
        ->and(DB::table('import_code_quotation')->count())->toBe(5645)
        ->and(ImportQuotation::whereColumn('end_page', '>', 'start_page')->count())->toBe(299)
        ->and(ImportQuotation::whereNotNull('comment')->count())->toBe(14)
        ->and(ImportQuotation::where('text', '')->count())->toBe(0)
        ->and($r['documents']['total'])->toBe(86)->and($r['documents']['distinct_files'])->toBe(85)
        ->and($r['quotations']['in_source'])->toBe(4665)->and($r['quotations']['coded'])->toBe(2678)->and($r['quotations']['uncoded'])->toBe(1987)
        ->and($r['quotations']['unsupported_count'])->toBe(0)
        ->and($r['quotations']['staged'])->toBe(2674)->and($r['quotations']['moved_from_duplicates'])->toBe(5)->and($r['quotations']['merged_with_duplicates'])->toBe(4)
        ->and($r['codes']['by_kind'])->toEqual(['priority_action' => 16, 'score' => 12, 'constraint' => 1, 'unknown' => 0])
        ->and($r['codes']['unused'])->toBe([])
        ->and($r['codings'])->toBe(5653)
        ->and($r['warnings'])->toBe([])
        ->and($r['documents']['without_text_layer'])->toBe(['National Agrifood systems Investment Plan (NASIP) 2026-2027']);

    // Staging the same project again leaves exactly the same rows (a retry never duplicates anything).
    $counts = fn () => [ImportDocument::count(), ImportDocumentPage::count(), ImportCode::count(), ImportQuotation::count(), DB::table('import_code_quotation')->count()];
    $before = $counts();
    app(ImportStager::class)->stage($import, app(ProjectParserRegistry::class)->get('atlasti')->parse($path));
    expect($counts())->toBe($before);

    // The longest page text and quotation survive the round trip through the database unchanged.
    $longest = ImportDocumentPage::orderByRaw('LENGTH(source_text) desc')->first();
    expect(strlen($longest->source_text))->toBe(11404);
    expect(strlen(ImportQuotation::orderByRaw('LENGTH(text) desc')->first()->text))->toBe(9759);
});
