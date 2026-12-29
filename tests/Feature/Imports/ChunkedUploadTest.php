<?php

use App\Enums\ImportStatus;
use App\Jobs\ParseImportJob;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Tests\Support\MappingFixtures;

beforeEach(function () {
    Bus::fake([ParseImportJob::class]);
    config(['imports.upload.chunk_size' => 10]);
    // Never the real storage folder: a test assessment can have the same id as one in the development database.
    $this->root = sys_get_temp_dir().'/import-upload-test-'.uniqid();
    config(['imports.upload.storage_path' => $this->root]);
    $this->assessment = Assessment::factory()->create();
    $this->admin = MappingFixtures::assessmentAdmin($this->assessment);
    $this->content = 'PK'.str_repeat('abcdefghij', 2).'xyz'; // 25 bytes: 3 pieces of 10, 10 and 5
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

function begin(array $override = [], ?User $as = null)
{
    return test()->actingAs($as ?? test()->admin)->postJson(route('import-uploads.begin'), $override + [
        'assessment_id' => test()->assessment->id,
        'format' => 'atlasti',
        'filename' => 'Kenya 2026.atlasti',
        'size' => strlen(test()->content),
    ]);
}

function sendPiece(string $id, int $index, ?string $content = null, ?User $as = null)
{
    $content ??= substr(test()->content, $index * 10, 10);

    return test()->actingAs($as ?? test()->admin)->call('PUT', route('import-uploads.chunk', [$id, $index]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], $content);
}

it('receives a file in pieces and starts the import', function () {
    $id = begin()->assertOk()->assertJsonPath('chunks', 3)->json('id');
    foreach ([0, 1, 2] as $i) {
        sendPiece($id, $i)->assertOk();
    }

    $response = $this->actingAs($this->admin)->postJson(route('import-uploads.finish', $id))->assertOk();

    $import = Import::findOrFail($response->json('import_id'));
    expect($import->status)->toBe(ImportStatus::Uploaded)
        ->and($import->original_filename)->toBe('Kenya 2026.atlasti')
        ->and($import->user_id)->toBe($this->admin->id)
        ->and($import->content_hash)->toBe(hash('sha256', $this->content))
        ->and(file_get_contents($import->stored_path))->toBe($this->content)
        ->and(File::exists($this->root.'/import-uploads/'.$id))->toBeFalse();
    expect($response->json('url'))->toContain('/imports/'.$import->id);
    Bus::assertDispatched(ParseImportJob::class);
});

it('accepts a piece sent again', function () {
    $id = begin()->json('id');
    sendPiece($id, 0)->assertOk();
    sendPiece($id, 0)->assertOk();
});

it('refuses a piece of the wrong size or index', function () {
    $id = begin()->json('id');

    sendPiece($id, 0, 'short')->assertStatus(422);
    sendPiece($id, 5)->assertStatus(422);
});

it('refuses to finish while a piece is missing', function () {
    $id = begin()->json('id');
    sendPiece($id, 0)->assertOk();

    $this->actingAs($this->admin)->postJson(route('import-uploads.finish', $id))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'missing'));
    expect(Import::count())->toBe(0);
});

it('refuses a file that is not a zip archive or whose size does not match', function () {
    $this->content = 'XX'.str_repeat('a', 23);
    $id = begin()->json('id');
    foreach ([0, 1, 2] as $i) {
        sendPiece($id, $i)->assertOk();
    }

    $this->actingAs($this->admin)->postJson(route('import-uploads.finish', $id))->assertStatus(422);
    expect(Import::count())->toBe(0);
});

it('refuses another extension, an empty file and a file over the limit before anything is sent', function () {
    begin(['filename' => 'project.zip'])->assertStatus(422);
    begin(['size' => 0])->assertStatus(422);
    config(['imports.upload.max_size' => 10]);
    begin()->assertStatus(422);
});

it('refuses an upload while the assessment has an import in progress', function () {
    Import::factory()->create(['assessment_id' => $this->assessment->id, 'status' => ImportStatus::AwaitingMapping]);

    begin()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'already has an import'));
});

it('refuses a file that was already imported into the assessment', function () {
    Import::factory()->create(['assessment_id' => $this->assessment->id, 'status' => ImportStatus::Completed, 'content_hash' => hash('sha256', $this->content)]);
    $id = begin()->json('id');
    foreach ([0, 1, 2] as $i) {
        sendPiece($id, $i)->assertOk();
    }

    $this->actingAs($this->admin)->postJson(route('import-uploads.finish', $id))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'already imported'));
    expect(Import::where('status', ImportStatus::Uploaded)->count())->toBe(0);
});

it('is only for admins of the assessment', function () {
    $member = User::factory()->create();

    begin(as: $member)->assertForbidden();
});

it('needs a signed-in user', function () {
    $this->postJson(route('import-uploads.begin'))->assertUnauthorized();
});

it('does not let someone else add to an upload', function () {
    $id = begin()->json('id');
    $other = MappingFixtures::assessmentAdmin(Assessment::factory()->create());

    sendPiece($id, 0, as: $other)->assertForbidden();
    $this->actingAs($other)->postJson(route('import-uploads.finish', $id))->assertForbidden();
    $this->actingAs($other)->deleteJson(route('import-uploads.abort', $id))->assertForbidden();
});

it('does not take an upload id that is not one', function () {
    $this->actingAs($this->admin)->deleteJson(route('import-uploads.abort', 'not-a-uuid'))->assertStatus(422);
    sendPiece('not-a-uuid', 0)->assertStatus(422);
});

it('deletes the pieces on abort and prunes the old unfinished uploads', function () {
    $id = begin()->json('id');
    $old = begin()->json('id');
    touch($this->root.'/import-uploads/'.$old, now()->subDays(3)->getTimestamp());

    $this->artisan('import:prune-uploads')->assertSuccessful();
    expect(File::exists($this->root.'/import-uploads/'.$old))->toBeFalse()->and(File::exists($this->root.'/import-uploads/'.$id))->toBeTrue();

    $this->actingAs($this->admin)->deleteJson(route('import-uploads.abort', $id))->assertOk();
    expect(File::exists($this->root.'/import-uploads/'.$id))->toBeFalse();
});
