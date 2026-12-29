<?php

use App\Enums\ImportStatus;
use App\Jobs\ParseImportJob;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\ImportDocument;
use App\Models\ImportQuotation;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AtlasiProjectBuilder;

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/atlasti_*') ?: [] as $f) {
        @unlink($f);
    }
});

function projectFile(): string
{
    return AtlasiProjectBuilder::make()
        ->document('Doc A', ['Hello world. First page.', 'Second page text.'])
        ->document('Policy', ['Policy text here.'])
        ->duplicateDocument('Policy_2009', 'Policy')
        ->document('No text layer', [])
        ->code('1.1_Integrate AE and RA')
        ->code('APIIS 2_Programmatic')
        ->quotation('Doc A', 1, 2, 14, 5, codes: ['1.1_Integrate AE and RA', 'APIIS 2_Programmatic'])
        ->quotation('Doc A', 1, 1, 1, 5, codes: ['1.1_Integrate AE and RA'])
        ->quotation('Doc A', 2, 2, 1, 4)
        ->write();
}

it('imports a project and prints the report', function () {
    $assessment = Assessment::factory()->create();

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id])
        ->expectsOutputToContain('is ready for mapping')
        ->expectsOutputToContain('Documents')
        ->expectsOutputToContain('Duplicate document: Policy_2009 is the same file as Policy')
        ->expectsOutputToContain('No text layer: No text layer')
        ->assertSuccessful();
});

it('creates the import and stages the data', function () {
    $assessment = Assessment::factory()->create();
    $path = projectFile();

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => $path, 'assessment' => $assessment->id])->assertSuccessful();

    $import = Import::firstOrFail();
    expect($import->assessment_id)->toBe($assessment->id)
        ->and($import->status)->toBe(ImportStatus::AwaitingMapping)
        ->and($import->source_format)->toBe('atlasti')
        ->and($import->original_filename)->toBe(basename($path))
        ->and($import->stored_path)->toBe(realpath($path))
        ->and($import->content_hash)->toBe(hash_file('sha256', $path))
        ->and($import->user_id)->toBeNull()
        ->and(ImportDocument::count())->toBe(4)
        ->and(ImportQuotation::count())->toBe(2);
});

it('prints the result as JSON', function () {
    $assessment = Assessment::factory()->create();

    $code = Artisan::call('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id, '--json' => true]);
    $out = json_decode(Artisan::output(), true);

    expect($code)->toBe(0)->and($out['status'])->toBe('awaiting_mapping')->and($out['import_id'])->toBe(Import::first()->id)
        ->and($out['report']['quotations']['staged'])->toBe(2)->and($out['report']['documents']['total'])->toBe(4);
});

it('does a dry run without writing anything', function () {
    $assessment = Assessment::factory()->create();

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id, '--dry-run' => true])
        ->expectsOutputToContain('Dry run: nothing was written')
        ->assertSuccessful();

    expect(Import::count())->toBe(0)->and(ImportDocument::count())->toBe(0)->and(ImportQuotation::count())->toBe(0);

    $code = Artisan::call('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id, '--dry-run' => true, '--json' => true]);
    $out = json_decode(Artisan::output(), true);
    expect($code)->toBe(0)->and($out['dry_run'])->toBeTrue()->and($out['report']['quotations']['staged'])->toBe(2);
});

it('does not stop a dry run because an import is in progress', function () {
    $assessment = Assessment::factory()->create();
    Import::factory()->create(['assessment_id' => $assessment->id, 'status' => ImportStatus::AwaitingMapping]);

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id, '--dry-run' => true])->assertSuccessful();
});

it('records the user by id or by email', function () {
    $assessment = Assessment::factory()->create();
    $user = User::factory()->create();

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id, '--user' => $user->email])->assertSuccessful();
    expect(Import::first()->user_id)->toBe($user->id);

    Import::query()->update(['status' => ImportStatus::RolledBack]);
    $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id, '--user' => (string) $user->id])->assertSuccessful();
    expect(Import::latest('id')->first()->user_id)->toBe($user->id);
});

it('refuses bad input with a clear message and writes nothing', function (callable $args, string $message) {
    $assessment = Assessment::factory()->create();

    $this->artisan('import:run', $args($assessment))->expectsOutputToContain($message)->assertFailed();

    expect(Import::count())->toBe(0);
})->with([
    'unknown format' => [fn ($a) => ['format' => 'nope', 'path' => projectFile(), 'assessment' => $a->id], 'Unknown import format "nope". Available formats: atlasti.'],
    'missing file' => [fn ($a) => ['format' => 'atlasti', 'path' => '/no/such.atlasti', 'assessment' => $a->id], 'cannot be found or read'],
    'directory' => [fn ($a) => ['format' => 'atlasti', 'path' => sys_get_temp_dir(), 'assessment' => $a->id], 'cannot be found or read'],
    'unknown assessment' => [fn ($a) => ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $a->id + 999], 'does not exist'],
    'assessment not a number' => [fn ($a) => ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => 'kenya'], 'numeric id'],
    'unknown user' => [fn ($a) => ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $a->id, '--user' => 'nobody@example.org'], 'does not exist'],
]);

it('does not import into a deleted assessment', function () {
    $assessment = Assessment::factory()->create();
    $assessment->delete();

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id])->assertFailed();
    expect(Import::count())->toBe(0);
});

it('allows only one import in progress per assessment', function (ImportStatus $status, bool $blocks) {
    $assessment = Assessment::factory()->create();
    Import::factory()->create(['assessment_id' => $assessment->id, 'status' => $status]);
    // The command runs when this statement ends, so do not keep the pending command in a variable.
    $blocks
        ? $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id])->expectsOutputToContain('already has an import in progress')->assertFailed()
        : $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id])->assertSuccessful();
    expect(Import::count())->toBe($blocks ? 1 : 2);
})->with([
    'uploaded' => [ImportStatus::Uploaded, true],
    'awaiting mapping' => [ImportStatus::AwaitingMapping, true],
    'building' => [ImportStatus::Building, true],
    'awaiting review' => [ImportStatus::AwaitingReview, true],
    'completed' => [ImportStatus::Completed, false],
    'failed' => [ImportStatus::Failed, false],
    'rolled back' => [ImportStatus::RolledBack, false],
]);

it('does not block another assessment', function () {
    $a = Assessment::factory()->create();
    $b = Assessment::factory()->create();
    Import::factory()->create(['assessment_id' => $a->id, 'status' => ImportStatus::AwaitingMapping]);

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $b->id])->assertSuccessful();
});

it('refuses a file that was already imported into the assessment, but not after a rollback', function () {
    $assessment = Assessment::factory()->create();
    $path = projectFile();
    Import::factory()->create(['assessment_id' => $assessment->id, 'status' => ImportStatus::Completed, 'content_hash' => hash_file('sha256', $path)]);

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => $path, 'assessment' => $assessment->id])
        ->expectsOutputToContain('already imported')->assertFailed();

    Import::query()->update(['status' => ImportStatus::RolledBack]);
    $this->artisan('import:run', ['format' => 'atlasti', 'path' => $path, 'assessment' => $assessment->id])->assertSuccessful();
});

it('lets the same file go into a different assessment', function () {
    $path = projectFile();
    $a = Assessment::factory()->create();
    $b = Assessment::factory()->create();
    Import::factory()->create(['assessment_id' => $a->id, 'status' => ImportStatus::Completed, 'content_hash' => hash_file('sha256', $path)]);

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => $path, 'assessment' => $b->id])->assertSuccessful();
});

it('reports a problem with the file, keeps the failed import and exits with an error', function (callable $file, string $message) {
    $assessment = Assessment::factory()->create();

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => $file(), 'assessment' => $assessment->id])
        ->expectsOutputToContain($message)->assertFailed();

    $import = Import::firstOrFail();
    expect($import->status)->toBe(ImportStatus::Failed)->and($import->error)->toContain($message)->and(ImportDocument::count())->toBe(0);
})->with([
    'unknown version' => [fn () => AtlasiProjectBuilder::make()->version('99.0.1')->write(), '"99.0.1" is not supported'],
    'not a zip' => [function () {
        $p = tempnam(sys_get_temp_dir(), 'atlasti_');
        file_put_contents($p, 'text');

        return $p;
    }, 'not a zip'],
]);

it('prints a failure as JSON', function () {
    $assessment = Assessment::factory()->create();

    $code = Artisan::call('import:run', ['format' => 'atlasti', 'path' => AtlasiProjectBuilder::make()->version('99.0.1')->write(), 'assessment' => $assessment->id, '--json' => true]);
    $out = json_decode(Artisan::output(), true);

    expect($code)->toBe(1)->and($out['status'])->toBe('failed')->and($out['error'])->toContain('99.0.1');
});

it('queues the parse stage with --queue', function () {
    Queue::fake();
    $assessment = Assessment::factory()->create();

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => projectFile(), 'assessment' => $assessment->id, '--queue' => true])
        ->expectsOutputToContain('is queued')->assertSuccessful();

    Queue::assertPushed(ParseImportJob::class, fn ($job) => $job->import->is(Import::first()));
    expect(Import::first()->status)->toBe(ImportStatus::Uploaded)->and(ImportDocument::count())->toBe(0);
});
