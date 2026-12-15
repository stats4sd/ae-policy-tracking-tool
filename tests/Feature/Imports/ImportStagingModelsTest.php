<?php

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Enums\ImportQuotationStatus;
use App\Enums\ImportStatus;
use App\Models\Assessment;
use App\Models\DefaultPriorityAction;
use App\Models\DocumentType;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\ImportCodeAlias;
use App\Models\ImportDocument;
use App\Models\ImportDocumentGroupAlias;
use App\Models\ImportDocumentPage;
use App\Models\ImportQuotation;
use App\Models\Score;
use Illuminate\Database\QueryException;

it('creates every staging model from its factory with the default values', function () {
    $quotation = ImportQuotation::factory()->create()->fresh();
    $import = $quotation->import;

    expect($import->status)->toBe(ImportStatus::Uploaded)
        ->and($quotation->status)->toBe(ImportQuotationStatus::Pending)
        ->and($quotation->importDocument->import_id)->toBe($import->id)
        ->and($quotation->spansPages())->toBeFalse();

    $code = ImportCode::factory()->create(['import_id' => $import->id])->fresh();
    expect($code->target_type)->toBe(ImportCodeTarget::Unmapped)
        ->and($code->match_status)->toBe(ImportMatchStatus::Unmapped)
        ->and($code->quotation_count)->toBe(0);
});

it('relates an import to its assessment, documents, codes and quotations', function () {
    $assessment = Assessment::factory()->create();
    $import = Import::factory()->create(['assessment_id' => $assessment->id]);
    $doc = ImportDocument::factory()->create(['import_id' => $import->id]);
    $code = ImportCode::factory()->create(['import_id' => $import->id]);
    $q = ImportQuotation::factory()->create(['import_document_id' => $doc->id]);
    $q->codes()->attach($code);
    ImportDocumentPage::create(['import_document_id' => $doc->id, 'page_number' => 1, 'source_text' => 'Page text']);

    expect($assessment->imports)->toHaveCount(1)
        ->and($import->documents)->toHaveCount(1)
        ->and($import->codes)->toHaveCount(1)
        ->and($import->quotations)->toHaveCount(1)
        ->and($q->codes->first()->is($code))->toBeTrue()
        ->and($code->quotations->first()->is($q))->toBeTrue()
        ->and($doc->pages->first()->source_text)->toBe('Page text')
        ->and($doc->pages->first()->importDocument->is($doc))->toBeTrue();
});

it('casts json columns, enums and dates', function () {
    $import = Import::factory()->create([
        'status' => ImportStatus::AwaitingMapping,
        'report' => ['documents' => 86, 'note' => 'ü “q”'],
        'priority_action_snapshot' => [['code' => '1.1']],
        'parsed_at' => '2026-12-16 10:00:00',
    ])->fresh();
    $doc = ImportDocument::factory()->create(['import_id' => $import->id, 'group_names' => ['KEN_Acts', 'KEN_Policies'], 'include' => false]);
    $q = ImportQuotation::factory()->create([
        'import_document_id' => $doc->id,
        'source_position' => ['sPage' => 1, 'eIndex' => 5],
        'flags' => ['score_conflict'],
        'status' => ImportQuotationStatus::NeedsReview,
        'end_page' => 3,
        'source_created_at' => '2026-05-22 04:50:08',
    ])->fresh();

    expect($import->status)->toBe(ImportStatus::AwaitingMapping)
        ->and($import->report)->toEqual(['documents' => 86, 'note' => 'ü “q”'])   // MySQL JSON does not keep the order of object keys
        ->and($import->priority_action_snapshot)->toBe([['code' => '1.1']])
        ->and($import->parsed_at->format('Y-m-d H:i:s'))->toBe('2026-12-16 10:00:00')
        ->and($doc->fresh()->group_names)->toBe(['KEN_Acts', 'KEN_Policies'])
        ->and($doc->fresh()->include)->toBeFalse()
        ->and($q->source_position)->toEqual(['sPage' => 1, 'eIndex' => 5])
        ->and($q->flags)->toBe(['score_conflict'])
        ->and($q->status)->toBe(ImportQuotationStatus::NeedsReview)
        ->and($q->spansPages())->toBeTrue()
        ->and($q->source_created_at->format('Y-m-d H:i:s'))->toBe('2026-05-22 04:50:08');
});

it('stores a long page text and long quotation text', function () {
    $doc = ImportDocument::factory()->create();
    $text = str_repeat('Ünïcode text “quoted”. ', 6000);   // about 150 KB, beyond a plain TEXT column
    ImportDocumentPage::create(['import_document_id' => $doc->id, 'page_number' => 1, 'source_text' => $text]);
    $q = ImportQuotation::factory()->create(['import_document_id' => $doc->id, 'text' => $text]);

    expect(ImportDocumentPage::first()->source_text)->toBe($text)->and($q->fresh()->text)->toBe($text);
});

it('knows which statuses are active', function () {
    expect(ImportStatus::Uploaded->isActive())->toBeTrue()
        ->and(ImportStatus::AwaitingReview->isActive())->toBeTrue()
        ->and(ImportStatus::Completed->isActive())->toBeFalse()
        ->and(ImportStatus::Failed->isActive())->toBeFalse()
        ->and(ImportStatus::RolledBack->isActive())->toBeFalse();

    $assessment = Assessment::factory()->create();
    foreach (ImportStatus::cases() as $s) {
        Import::factory()->create(['assessment_id' => $assessment->id, 'status' => $s]);
    }
    expect(Import::active()->where('assessment_id', $assessment->id)->count())->toBe(5);
});

it('enforces uniqueness inside one import but allows the same ids in another', function () {
    $import = Import::factory()->create();
    $other = Import::factory()->create();
    $doc = ImportDocument::factory()->create(['import_id' => $import->id, 'source_ref' => '1', 'source_guid' => 'G1']);

    expect(fn () => ImportDocument::factory()->create(['import_id' => $import->id, 'source_ref' => '1']))->toThrow(QueryException::class)
        ->and(fn () => ImportDocument::factory()->create(['import_id' => $import->id, 'source_guid' => 'G1']))->toThrow(QueryException::class);
    ImportDocument::factory()->create(['import_id' => $other->id, 'source_ref' => '1', 'source_guid' => 'G1']);

    ImportCode::factory()->create(['import_id' => $import->id, 'source_guid' => 'C1']);
    expect(fn () => ImportCode::factory()->create(['import_id' => $import->id, 'source_guid' => 'C1']))->toThrow(QueryException::class);

    ImportQuotation::factory()->create(['import_document_id' => $doc->id, 'source_guid' => 'Q1', 'source_ref' => '1:1']);
    expect(fn () => ImportQuotation::factory()->create(['import_document_id' => $doc->id, 'source_guid' => 'Q1']))->toThrow(QueryException::class)
        ->and(fn () => ImportQuotation::factory()->create(['import_document_id' => $doc->id, 'source_ref' => '1:1']))->toThrow(QueryException::class);

    ImportDocumentPage::create(['import_document_id' => $doc->id, 'page_number' => 1]);
    expect(fn () => ImportDocumentPage::create(['import_document_id' => $doc->id, 'page_number' => 1]))->toThrow(QueryException::class);
});

it('does not allow the same coding twice', function () {
    $q = ImportQuotation::factory()->create();
    $code = ImportCode::factory()->create(['import_id' => $q->import_id]);
    $q->codes()->attach($code);

    expect(fn () => $q->codes()->attach($code))->toThrow(QueryException::class);
});

it('deletes staging rows with their import and with their assessment', function () {
    $q = ImportQuotation::factory()->create();
    $import = $q->import;
    $code = ImportCode::factory()->create(['import_id' => $import->id]);
    $q->codes()->attach($code);
    ImportDocumentPage::create(['import_document_id' => $q->import_document_id, 'page_number' => 1]);

    $import->delete();

    expect(ImportDocument::count())->toBe(0)->and(ImportQuotation::count())->toBe(0)->and(ImportCode::count())->toBe(0)
        ->and(ImportDocumentPage::count())->toBe(0)->and(DB::table('import_code_quotation')->count())->toBe(0);

    $q2 = ImportQuotation::factory()->create();
    $q2->import->assessment->forceDelete();   // the assessment is soft-deleted otherwise, and the database cascade only runs on a real delete
    expect(Import::count())->toBe(0)->and(ImportQuotation::count())->toBe(0);
});

it('keeps staging rows when a linked platform row is removed', function () {
    $score = Score::factory()->create();
    $default = DefaultPriorityAction::factory()->create();
    $type = DocumentType::factory()->create();
    $import = Import::factory()->create();
    $code = ImportCode::factory()->create(['import_id' => $import->id, 'score_id' => $score->id, 'default_priority_action_id' => $default->id]);
    $doc = ImportDocument::factory()->create(['import_id' => $import->id, 'document_type_id' => $type->id]);
    $dup = ImportDocument::factory()->create(['import_id' => $import->id, 'duplicate_of_id' => $doc->id]);

    $score->delete();
    $type->delete();
    $doc->delete();

    expect($code->fresh()->score_id)->toBeNull()
        ->and($dup->fresh()->duplicate_of_id)->toBeNull()
        ->and(ImportCode::find($code->id))->not->toBeNull();
});

it('stores code and document group aliases once per normalised name', function () {
    $default = DefaultPriorityAction::factory()->create();
    $type = DocumentType::factory()->create();
    $import = Import::factory()->create();

    ImportCodeAlias::create(['normalised_name' => '1.1_integrate', 'target_type' => ImportCodeTarget::PriorityAction, 'default_priority_action_id' => $default->id, 'source_import_id' => $import->id]);
    ImportDocumentGroupAlias::create(['normalised_name' => 'ken_acts', 'document_type_id' => $type->id, 'source_import_id' => $import->id]);

    expect(ImportCodeAlias::first()->target_type)->toBe(ImportCodeTarget::PriorityAction)
        ->and(ImportCodeAlias::first()->defaultPriorityAction->is($default))->toBeTrue()
        ->and(ImportDocumentGroupAlias::first()->documentType->is($type))->toBeTrue()
        ->and(fn () => ImportCodeAlias::create(['normalised_name' => '1.1_integrate', 'target_type' => ImportCodeTarget::Ignore]))->toThrow(QueryException::class)
        ->and(fn () => ImportDocumentGroupAlias::create(['normalised_name' => 'ken_acts', 'document_type_id' => $type->id]))->toThrow(QueryException::class);

    $import->delete();
    expect(ImportCodeAlias::first()->source_import_id)->toBeNull();
});
