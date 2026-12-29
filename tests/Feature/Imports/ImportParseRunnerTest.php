<?php

use App\Enums\ImportStatus;
use App\Imports\Atlasti\AtlastiProjectParser;
use App\Imports\Contracts\ProjectParser;
use App\Imports\Data\ParsedDocument;
use App\Imports\Data\ParsedProject;
use App\Imports\ImportParseRunner;
use App\Imports\ImportReportBuilder;
use App\Imports\ImportStager;
use App\Imports\Mapping\ImportAutoMapper;
use App\Imports\ProjectParserRegistry;
use App\Jobs\ParseImportJob;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\ImportDocument;
use App\Models\ImportDocumentPage;
use App\Models\ImportQuotation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AtlasiProjectBuilder;

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/atlasti_*') ?: [] as $f) {
        @unlink($f);
    }
});

function sampleProject(): AtlasiProjectBuilder
{
    return AtlasiProjectBuilder::make()
        ->document('Doc A', ['Hello world. First page.', 'Second page text.', 'Third page.'])
        ->document('Policy', ['Policy text here.'])
        ->duplicateDocument('Policy_2009', 'Policy')
        ->document('No text layer', [])
        ->document('Broken', ['x'])
        ->rawPlut('Broken', 'PLUT'.pack('vvV', 12, 3, 1000).'garbage')
        ->code('1.1_Integrate AE and RA', comment: 'About integration')
        ->code('APIIS 2_Programmatic')
        ->code('Constraint')
        ->code('Unused code')
        ->quotation('Doc A', 1, 1, 1, 5, codes: ['1.1_Integrate AE and RA'], comment: 'A comment')
        ->quotation('Doc A', 1, 3, 14, 5, codes: ['1.1_Integrate AE and RA', 'APIIS 2_Programmatic'])
        ->quotation('Doc A', 2, 2, 1, 6)                                    // uncoded
        ->quotation('Policy', 1, 1, 1, 6, codes: ['APIIS 2_Programmatic'])
        ->quotation('Policy_2009', 1, 1, 1, 6, codes: ['Constraint'])
        ->quotation('Broken', 1, 1, 1, 1, codes: ['Constraint'])
        ->quotation('Doc A', 1, 1, 1, 900, codes: ['Constraint'])            // does not fit the page
        ->documentGroup('KEN_Acts', ['Doc A'])
        ->documentGroup('KEN_Policies', ['Policy', 'Policy_2009'])
        ->codeGroup('APII Scores', ['APIIS 2_Programmatic', 'Constraint']);
}

function newImport(string $path, array $attrs = []): Import
{
    return Import::factory()->create(['stored_path' => $path, 'content_hash' => null, 'source_project_id' => null, 'source_version' => null] + $attrs);
}

it('stages a project and moves the import to awaiting mapping', function () {
    $import = newImport(sampleProject()->write());

    $result = app(ImportParseRunner::class)->run($import);

    expect($result->status)->toBe(ImportStatus::AwaitingMapping)
        ->and($result->error)->toBeNull()
        ->and($result->parsed_at)->not->toBeNull()
        ->and($result->source_version)->toBe('26.0.102')
        ->and($result->source_project_id)->not->toBeNull()
        ->and($result->content_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($import->documents()->count())->toBe(5)
        ->and($import->codes()->count())->toBe(4)
        ->and($import->quotations()->count())->toBe(3)
        ->and(DB::table('import_code_quotation')->count())->toBe(5);
});

it('stages the quotations of a duplicate document on the document that is kept', function () {
    $project = AtlasiProjectBuilder::make()
        ->document('Policy', ['Policy text here.'])
        ->duplicateDocument('Policy_2009', 'Policy')
        ->code('Action')
        ->code('Score')
        ->quotation('Policy', 1, 1, 1, 6, codes: ['Action'])
        ->quotation('Policy_2009', 1, 1, 1, 6, codes: ['Action', 'Score'])   // repeats the one on the kept document
        ->quotation('Policy_2009', 1, 1, 8, 11, codes: ['Score']);           // only on the duplicate

    $import = app(ImportParseRunner::class)->run(newImport($project->write()));
    $kept = $import->documents()->where('name', 'Policy')->firstOrFail();
    $quotations = $import->quotations()->with('codes')->orderBy('start_index')->get();

    expect($quotations)->toHaveCount(2)
        ->and($quotations->pluck('import_document_id')->unique()->all())->toBe([$kept->id])
        ->and($quotations[0]->codes->pluck('name')->all())->toEqualCanonicalizing(['Action', 'Score'])
        ->and($quotations[1]->text)->toBe('text')
        ->and($quotations[1]->codes->pluck('name')->all())->toBe(['Score'])
        ->and($import->codes()->pluck('quotation_count', 'name')->all())->toEqual(['Action' => 1, 'Score' => 2])
        ->and($import->report['quotations'])->toMatchArray(['coded' => 3, 'staged' => 2, 'moved_from_duplicates' => 1, 'merged_with_duplicates' => 1]);
});

it('writes documents with duplicates, groups, unsupported reasons and the include flag', function () {
    $import = app(ImportParseRunner::class)->run(newImport(sampleProject()->write()));
    $docs = $import->documents()->get()->keyBy('name');

    expect($docs['Doc A']->include)->toBeTrue()->and($docs['Doc A']->page_count)->toBe(3)->and($docs['Doc A']->group_names)->toBe(['KEN_Acts'])
        ->and($docs['Policy']->include)->toBeTrue()->and($docs['Policy']->duplicate_of_id)->toBeNull()
        ->and($docs['Policy_2009']->include)->toBeFalse()->and($docs['Policy_2009']->duplicate_of_id)->toBe($docs['Policy']->id)
        ->and($docs['No text layer']->include)->toBeTrue()->and($docs['No text layer']->page_count)->toBe(0)
        ->and($docs['Broken']->include)->toBeFalse()->and($docs['Broken']->isSupported())->toBeFalse()
        ->and($docs['Broken']->unsupported_reason)->toContain('damaged')
        ->and($docs['Doc A']->content_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($docs['Broken']->content_hash)->not->toBeNull();
});

it('stores page text once per distinct file', function () {
    $import = app(ImportParseRunner::class)->run(newImport(sampleProject()->write()));
    $docs = $import->documents()->get()->keyBy('name');

    expect(ImportDocumentPage::count())->toBe(4)   // Doc A 3 + Policy 1; the duplicate, the empty and the broken document add none
        ->and($docs['Doc A']->pages()->orderBy('page_number')->pluck('source_text', 'page_number')->all())
        ->toBe([1 => 'Hello world. First page.', 2 => 'Second page text.', 3 => 'Third page.'])
        ->and($docs['Policy_2009']->pages()->count())->toBe(0);
});

it('stages quotations with their text, positions, authors and dates, and counts codings per code', function () {
    $import = app(ImportParseRunner::class)->run(newImport(sampleProject()->write()));

    $q = ImportQuotation::where('start_page', 1)->where('end_page', 3)->firstOrFail();
    expect($q->text)->toBe('First page.Second page text.Third')
        ->and($q->start_index)->toBe(14)->and($q->end_index)->toBe(5)
        ->and($q->source_position)->toEqual(['type' => 'pdfIndexLoc', 'sPage' => 1, 'ePage' => 3, 'sIndex' => 14, 'eIndex' => 5])
        ->and($q->source_author)->toBe('Test Coder')
        ->and($q->source_created_at->format('Y-m-d H:i:s'))->toBe('2026-05-22 04:50:08')
        ->and($q->codes()->pluck('name')->all())->toEqualCanonicalizing(['1.1_Integrate AE and RA', 'APIIS 2_Programmatic'])
        ->and($q->status->value)->toBe('pending');

    $with = ImportQuotation::whereNotNull('comment')->firstOrFail();
    expect($with->comment)->toBe('A comment');

    $codes = ImportCode::where('import_id', $import->id)->get()->keyBy('name');
    expect($codes['1.1_Integrate AE and RA']->quotation_count)->toBe(2)
        ->and($codes['1.1_Integrate AE and RA']->description)->toBe('About integration')
        ->and($codes['APIIS 2_Programmatic']->quotation_count)->toBe(2)
        ->and($codes['Constraint']->quotation_count)->toBe(1)
        ->and($codes['Unused code']->quotation_count)->toBe(0)
        ->and($codes['APIIS 2_Programmatic']->group_names)->toBe(['APII Scores'])
        ->and($codes['Constraint']->target_type->value)->toBe('unmapped');
});

it('writes a report with counts and everything that was left out', function () {
    $r = app(ImportParseRunner::class)->run(newImport(sampleProject()->write()))->report;

    expect($r['source']['format'])->toBe('atlasti')
        ->and($r['documents']['total'])->toBe(5)
        ->and($r['documents']['distinct_files'])->toBe(4)
        ->and($r['documents']['supported'])->toBe(4)
        ->and($r['documents']['unsupported'][0]['name'])->toBe('Broken')
        ->and($r['documents']['duplicates'])->toBe([['name' => 'Policy_2009', 'duplicate_of' => 'Policy']])
        ->and($r['documents']['without_text_layer'])->toBe(['No text layer'])
        ->and($r['documents']['pages_counted_per_document'])->toBe(3 + 1 + 1 + 0)
        ->and($r['documents']['pages_stored'])->toBe(4)
        ->and($r['quotations']['in_source'])->toBe(7)
        ->and($r['quotations']['coded'])->toBe(6)
        ->and($r['quotations']['uncoded'])->toBe(1)
        ->and($r['quotations']['staged'])->toBe(3)
        ->and($r['quotations']['merged_with_duplicates'])->toBe(1)
        ->and($r['quotations']['unsupported_count'])->toBe(2)
        ->and(collect($r['quotations']['unsupported'])->pluck('reason')->implode('|'))->toContain('Broken')->toContain('outside page 1')
        ->and(collect($r['quotations']['unsupported'])->pluck('document_name')->all())->toEqualCanonicalizing(['Broken', 'Doc A'])
        ->and($r['quotations']['cross_page'])->toBe(1)
        ->and($r['quotations']['with_comment'])->toBe(1)
        ->and($r['codes']['total'])->toBe(4)
        ->and($r['codes']['by_kind'])->toEqual(['priority_action' => 1, 'score' => 1, 'constraint' => 1, 'unknown' => 1])
        ->and($r['codes']['unused'])->toBe(['Unused code'])
        ->and($r['codings'])->toBe(5)
        ->and($r['documents']['groups'])->toEqual(['KEN_Acts' => 1, 'KEN_Policies' => 2]);
});

it('can stage the same import again without duplicating rows', function () {
    $import = app(ImportParseRunner::class)->run(newImport(sampleProject()->write()));
    $project = app(ProjectParserRegistry::class)->get('atlasti')->parse($import->stored_path);
    $counts = fn () => [ImportDocument::count(), ImportDocumentPage::count(), ImportCode::count(), ImportQuotation::count(), DB::table('import_code_quotation')->count()];
    $before = $counts();

    app(ImportStager::class)->stage($import, $project);
    app(ImportStager::class)->stage($import, $project);

    expect($counts())->toBe($before);
});

it('leaves other imports alone when it stages one', function () {
    $a = app(ImportParseRunner::class)->run(newImport(sampleProject()->write()));
    $b = app(ImportParseRunner::class)->run(newImport(sampleProject()->write()));

    expect($a->documents()->count())->toBe(5)->and($b->documents()->count())->toBe(5)->and(ImportDocument::count())->toBe(10);
});

it('writes a lot of rows in batches', function () {
    $b = AtlasiProjectBuilder::make()->document('Big', array_map(fn ($i) => str_repeat("Page {$i} text. ", 40), range(1, 700)))->code('C');
    for ($i = 0; $i < 1300; $i++) {
        $b->quotation('Big', 1 + $i % 700, 1 + $i % 700, 1, 10, codes: ['C']);
    }
    $import = app(ImportParseRunner::class)->run(newImport($b->write()));

    expect($import->status)->toBe(ImportStatus::AwaitingMapping)
        ->and(ImportDocumentPage::count())->toBe(700)
        ->and(ImportQuotation::count())->toBe(1300)
        ->and(DB::table('import_code_quotation')->count())->toBe(1300);
});

it('records a problem with the file on the import and writes nothing', function (callable $file, string $message) {
    $import = app(ImportParseRunner::class)->run(newImport($file()));

    expect($import->status)->toBe(ImportStatus::Failed)->and($import->error)->toContain($message)->and($import->failed_at)->not->toBeNull()
        ->and(ImportDocument::count())->toBe(0)->and(ImportQuotation::count())->toBe(0);
})->with([
    'missing file' => [fn () => '/no/such/file.atlasti', 'cannot be found'],
    'not a zip' => [function () {
        $p = tempnam(sys_get_temp_dir(), 'atlasti_');
        file_put_contents($p, 'text');

        return $p;
    }, 'not a zip'],
    'unknown version' => [fn () => AtlasiProjectBuilder::make()->version('99.0.1')->write(), '"99.0.1" is not supported'],
]);

it('can be run again after a failure', function () {
    $path = sys_get_temp_dir().'/atlasti_retry.atlasti';
    file_put_contents($path, 'not a zip');
    $import = app(ImportParseRunner::class)->run(newImport($path));
    expect($import->status)->toBe(ImportStatus::Failed);

    sampleProject()->write($path);
    $import = app(ImportParseRunner::class)->run($import);

    expect($import->status)->toBe(ImportStatus::AwaitingMapping)->and($import->error)->toBeNull()->and($import->failed_at)->toBeNull()
        ->and($import->documents()->count())->toBe(5);
});

it('refuses to parse an import that is past the parse stage', function (ImportStatus $status) {
    $import = Import::factory()->create(['status' => $status]);

    expect(fn () => app(ImportParseRunner::class)->run($import))->toThrow(LogicException::class);
})->with([ImportStatus::AwaitingMapping, ImportStatus::Building, ImportStatus::AwaitingReview, ImportStatus::Completed, ImportStatus::RolledBack]);

it('marks the import failed and rethrows an unexpected error', function () {
    $registry = new ProjectParserRegistry;
    $registry->register(new class implements ProjectParser
    {
        public function format(): string
        {
            return 'boom';
        }

        public function supports(string $path): bool
        {
            return true;
        }

        public function parse(string $path): ParsedProject
        {
            throw new RuntimeException('disk exploded');
        }

        public function openDocument(string $path, ParsedDocument $document)
        {
            return fopen('php://memory', 'r');
        }
    });
    $file = sampleProject()->write();
    $import = newImport($file, ['source_format' => 'boom']);
    $runner = new ImportParseRunner($registry, new ImportStager, new ImportReportBuilder, app(ImportAutoMapper::class));

    expect(fn () => $runner->run($import))->toThrow(RuntimeException::class, 'disk exploded');
    expect($import->fresh()->status)->toBe(ImportStatus::Failed)->and($import->fresh()->error)->toContain('disk exploded');
});

it('fails for an import format nobody has registered', function () {
    $import = app(ImportParseRunner::class)->run(newImport(sampleProject()->write(), ['source_format' => 'nope']));

    expect($import->status)->toBe(ImportStatus::Failed)->and($import->error)->toContain('Unknown import format "nope"');
});

it('previews a project without writing to the database', function () {
    $file = sampleProject()->write();

    [$project, $report] = app(ImportParseRunner::class)->preview('atlasti', $file);

    expect($project->documents)->toHaveCount(5)->and($report['quotations']['staged'])->toBe(3)
        ->and(Import::count())->toBe(0)->and(ImportDocument::count())->toBe(0)->and(ImportQuotation::count())->toBe(0);
});

it('runs through the queued job', function () {
    $import = newImport(sampleProject()->write());

    ParseImportJob::dispatchSync($import);

    expect($import->fresh()->status)->toBe(ImportStatus::AwaitingMapping)->and(ImportQuotation::count())->toBe(3);
});

it('stages nothing for an import that was cancelled while the file was being read', function () {
    $registry = new ProjectParserRegistry;
    $registry->register(new class implements ProjectParser
    {
        public function format(): string
        {
            return 'slow';
        }

        public function supports(string $path): bool
        {
            return true;
        }

        public function parse(string $path): ParsedProject
        {
            Import::query()->update(['status' => ImportStatus::RolledBack]);   // someone cancels while this reads

            return (new AtlastiProjectParser)->parse($path);
        }

        public function openDocument(string $path, ParsedDocument $document)
        {
            return fopen('php://memory', 'r');
        }
    });
    $import = newImport(sampleProject()->write(), ['source_format' => 'slow']);
    $runner = new ImportParseRunner($registry, new ImportStager, new ImportReportBuilder, app(ImportAutoMapper::class));

    $result = $runner->run($import);

    expect($result->status)->toBe(ImportStatus::RolledBack)
        ->and(ImportDocument::count())->toBe(0)->and(ImportQuotation::count())->toBe(0)->and(ImportCode::count())->toBe(0);
});

it('marks the import failed when the job dies, so it does not stop the next upload', function () {
    $import = newImport(sampleProject()->write(), ['status' => ImportStatus::Parsing]);

    (new ParseImportJob($import))->failed(new RuntimeException('The worker was killed'));

    expect($import->fresh()->status)->toBe(ImportStatus::Failed)
        ->and($import->fresh()->error)->toContain('The worker was killed')
        ->and(Import::active()->count())->toBe(0);
});

it('leaves a cancelled import cancelled when its job dies afterwards', function () {
    $import = newImport(sampleProject()->write(), ['status' => ImportStatus::RolledBack]);

    (new ParseImportJob($import))->failed(new RuntimeException('The worker was killed'));

    expect($import->fresh()->status)->toBe(ImportStatus::RolledBack)->and($import->fresh()->error)->toBeNull();
});

it('keeps the previous staging rows when writing fails half way', function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('MySQL only (expected skip on SQLite): SQLite does not enforce column lengths, so the failure cannot be provoked. Run with DB_CONNECTION=mysql DB_DATABASE=ae_rehearsal_test.');
    }
    $import = app(ImportParseRunner::class)->run(newImport(sampleProject()->write()));
    $before = ImportQuotation::count();

    $bad = AtlasiProjectBuilder::make()->document('Doc', ['Some text.'])->code(str_repeat('x', 600))->quotation('Doc', 1, 1, 1, 4, codes: [str_repeat('x', 600)]);
    $project = (new AtlastiProjectParser)->parse($bad->write());

    expect(fn () => app(ImportStager::class)->stage($import, $project))->toThrow(QueryException::class);
    expect(ImportQuotation::count())->toBe($before)->and($import->documents()->count())->toBe(5);
});
