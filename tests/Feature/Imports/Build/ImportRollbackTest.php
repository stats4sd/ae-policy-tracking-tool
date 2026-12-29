<?php

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Enums\ImportStatus;
use App\Imports\Build\ImportBuilder;
use App\Imports\Build\ImportRollback;
use App\Imports\ImportStarter;
use App\Imports\Mapping\MappingConfirmer;
use App\Models\Extract;
use App\Models\Import;
use App\Models\ImportCodeAlias;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Score;
use App\Models\SearchTerm;
use App\Models\Theme;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\BuildFixtures;
use Tests\Support\MappingFixtures;

beforeEach(function () {
    BuildFixtures::fake();
    $this->s = BuildFixtures::scenario();
    $this->assessment = $this->s['import']->assessment;
});

function rollBack(?User $by = null)
{
    return app(ImportRollback::class)->rollback(test()->s['import']->fresh(), $by ?? test()->s['admin']);
}

function buildAll(): void
{
    app(ImportBuilder::class)->start(test()->s['import']->fresh(), test()->s['admin'], sync: true);
}

/** @return array<int, array<string, mixed>> the assessment's priority actions as plain rows, by id */
function actionRows(): array
{
    return PriorityAction::where('assessment_id', test()->assessment->id)->orderBy('id')->get(['id', 'code', 'short_name', 'name', 'recommendation_id', 'default_priority_action_id', 'import_id'])
        ->keyBy('id')->map->toArray()->all();
}

describe('rolling back a built import', function () {
    it('deletes the extracts, the documents with their PDF and pages, and the staging rows', function () {
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');
        BuildFixtures::quotation($this->s['document'], [$this->s['action'], $this->s['score']], 'Farmers will receive training on soil health', ['start_page' => 2, 'end_page' => 2]);
        buildAll();
        $policy = PolicyDocument::firstOrFail();
        $mediaPath = $policy->getFirstMedia('policy-documents')->getPath();
        expect(Extract::count())->toBe(2);

        $result = rollBack();

        $import = $this->s['import']->fresh();
        expect($result->extractsDeleted)->toBe(2)->and($result->documentsDeleted)->toBe(1)
            ->and(Extract::withTrashed()->count())->toBe(0)
            ->and(PolicyDocument::count())->toBe(0)
            ->and(DB::table('policy_document_pages')->count())->toBe(0)
            ->and(DB::table('extract_priority_action')->count())->toBe(0)
            ->and(file_exists($mediaPath))->toBeFalse()
            ->and($import->status)->toBe(ImportStatus::RolledBack)->and($import->rolled_back_at)->not->toBeNull()
            ->and($import->report['rollback']['extractsDeleted'])->toBe(2)
            ->and($import->documents()->count())->toBe(0)->and($import->quotations()->count())->toBe(0)->and($import->codes()->count())->toBe(0);
    });

    it('keeps the assessment itself and the aliases that were saved', function () {
        ImportCodeAlias::create(['normalised_name' => 'x', 'target_type' => ImportCodeTarget::Ignore, 'source_import_id' => $this->s['import']->id]);
        rollBack();

        expect($this->assessment->fresh())->not->toBeNull()->and(ImportCodeAlias::count())->toBe(1);
    });

    it('keeps a document that people added extracts to, and lists it', function () {
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');
        buildAll();
        $policy = PolicyDocument::firstOrFail();
        Extract::factory()->create(['policy_document_id' => $policy->id]);

        $result = rollBack();

        expect($result->documentsKept)->toBe(['KEN_Test Act_2012'])->and($result->documentsDeleted)->toBe(0)
            ->and(PolicyDocument::find($policy->id)->import_id)->toBeNull()
            ->and(Extract::count())->toBe(1);
    });

    it('can be done twice only once, and only by an admin of the assessment', function () {
        $member = User::factory()->create();
        $this->assessment->members()->attach($member->id);
        expect(fn () => rollBack($member))->toThrow(AuthorizationException::class);

        rollBack();
        expect(fn () => rollBack())->toThrow(LogicException::class);
    });

    it('works at any status, also before anything was built', function () {
        $this->s['import']->update(['status' => ImportStatus::Failed, 'mapping_confirmed_at' => null]);
        $before = actionRows();

        $result = rollBack();

        expect($result->extractsDeleted)->toBe(0)->and(actionRows())->toBe($before);
    });
});

describe('cancelling an import before its mapping is confirmed', function () {
    it('clears the staging rows, changes nothing in the assessment and lets another file be uploaded', function (ImportStatus $status) {
        $this->s['import']->update(['status' => $status, 'mapping_confirmed_at' => null]);
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'Some text');
        $before = actionRows();

        $result = rollBack();

        $import = $this->s['import']->fresh();
        expect($import->status)->toBe(ImportStatus::RolledBack)
            ->and($import->documents()->count())->toBe(0)->and($import->codes()->count())->toBe(0)->and($import->quotations()->count())->toBe(0)
            ->and($result->actionsRestored)->toBe(0)
            ->and(actionRows())->toBe($before)
            ->and(app(ImportStarter::class)->start($this->assessment, 'atlasti', '/tmp/other.atlasti', 'other-hash', $this->s['admin']))->toBeInstanceOf(Import::class);
    })->with([ImportStatus::Uploaded, ImportStatus::Parsing, ImportStatus::AwaitingMapping]);
});

describe('putting the priority actions back', function () {
    /** Confirms a real mapping that swaps two codes, renames one, adds a new action and removes all others. */
    function confirmChangingMapping(): void
    {
        $import = test()->s['import'];
        $import->codes()->delete();
        $actions = fn (string $code) => test()->assessment->priorityActions()->where('code', $code)->firstOrFail();
        $map = fn (string $name, string $code, string $new) => MappingFixtures::code($import, $name, [
            'target_type' => ImportCodeTarget::PriorityAction, 'match_status' => ImportMatchStatus::Matched,
            'proposed_code' => $new, 'proposed_short_name' => 'Short '.$name, 'proposed_name' => 'Full '.$name,
            'default_priority_action_id' => $actions($code)->default_priority_action_id, 'priority_action_id' => $actions($code)->id,
        ]);
        $map('Swap A', '1.2', '1.3');
        $map('Swap B', '1.3', '1.2');
        $map('Renamed', '2.1', '2.1');
        MappingFixtures::code($import, 'Brand new', [
            'target_type' => ImportCodeTarget::PriorityAction, 'match_status' => ImportMatchStatus::Matched,
            'proposed_code' => '5.9', 'proposed_short_name' => 'Brand new', 'proposed_name' => 'Brand new action',
        ]);
        $import->update(['mapping_confirmed_at' => null]);
        app(MappingConfirmer::class)->confirm($import->fresh(), test()->s['admin']);
    }

    it('restores renamed, swapped, removed and created actions and their keywords', function () {
        $before = actionRows();
        $termsBefore = SearchTerm::where('assessment_id', $this->assessment->id)->orderBy('id')->get()->map->only(['id', 'priority_action_id'])->all();
        confirmChangingMapping();
        expect(actionRows())->not->toBe($before)->and(count(actionRows()))->toBe(4);

        $result = rollBack();

        expect(actionRows())->toBe($before)
            ->and(SearchTerm::where('assessment_id', $this->assessment->id)->orderBy('id')->get()->map->only(['id', 'priority_action_id'])->all())->toBe($termsBefore)
            ->and($result->actionsDeleted)->toBe(1)->and($result->actionsKept)->toBe([]);
    });

    it('keeps an action the import created when people use it now, and lists it', function () {
        confirmChangingMapping();
        $created = PriorityAction::where('assessment_id', $this->assessment->id)->where('import_id', $this->s['import']->id)->firstOrFail();
        Theme::factory()->create(['priority_action_id' => $created->id, 'assessment_id' => $this->assessment->id]);

        $result = rollBack();

        expect(PriorityAction::find($created->id))->not->toBeNull()
            ->and($result->actionsKept)->toBe(['5.9 Brand new']);
    });

    it('also removes the extracts of the import before restoring, so an action used only by the import is removed', function () {
        confirmChangingMapping();
        $created = PriorityAction::where('assessment_id', $this->assessment->id)->where('import_id', $this->s['import']->id)->firstOrFail();
        $code = $this->s['import']->codes()->where('name', 'Brand new')->first();
        $code->update(['priority_action_id' => $created->id]);
        $this->s['import']->update(['status' => ImportStatus::AwaitingMapping, 'mapping_confirmed_at' => now()]);
        BuildFixtures::quotation($this->s['document'], [$code], 'The Government shall promote agroecological practices');
        $score = Score::first();
        buildAll();
        expect(Extract::count())->toBe(1)->and($created->fresh()->isInUse())->toBeTrue();

        rollBack();

        expect(PriorityAction::find($created->id))->toBeNull()->and(Extract::count())->toBe(0);
    });
});

describe('rolling back an older import after a newer one', function () {
    /** A second import of the same assessment whose mapping was confirmed after the first one's. */
    function newerConfirmedImport(): Import
    {
        $newer = MappingFixtures::import([], test()->assessment);
        MappingFixtures::code($newer, 'Added by the newer import', [
            'target_type' => ImportCodeTarget::PriorityAction, 'match_status' => ImportMatchStatus::Matched,
            'proposed_code' => '4.8', 'proposed_short_name' => 'Newer', 'proposed_name' => 'Newer action',
        ]);
        app(MappingConfirmer::class)->confirm($newer->fresh(), test()->s['admin']);

        return $newer->fresh();
    }

    it('is refused while the newer import has changed the priority actions, and changes nothing', function () {
        confirmChangingMapping();
        $this->s['import']->update(['status' => ImportStatus::Completed]);
        $newer = newerConfirmedImport();
        $afterNewer = actionRows();

        expect(fn () => rollBack())->toThrow(LogicException::class, "Roll back import #{$newer->id} first");

        expect(actionRows())->toBe($afterNewer)
            ->and($this->s['import']->fresh()->status)->toBe(ImportStatus::Completed);
    });

    it('is possible once the newer import is rolled back', function () {
        $before = actionRows();
        confirmChangingMapping();
        $this->s['import']->update(['status' => ImportStatus::Completed]);
        $newer = newerConfirmedImport();

        app(ImportRollback::class)->rollback($newer, $this->s['admin']);
        rollBack();

        expect(actionRows())->toBe($before);
    });

    it('is possible when the newer import has not confirmed a mapping', function () {
        confirmChangingMapping();
        $this->s['import']->update(['status' => ImportStatus::Completed]);
        MappingFixtures::import([], $this->assessment);

        rollBack();

        expect($this->s['import']->fresh()->status)->toBe(ImportStatus::RolledBack);
    });

    it('is possible when the older import never changed the priority actions', function () {
        $this->s['import']->update(['status' => ImportStatus::Failed, 'mapping_confirmed_at' => null]);
        $newer = newerConfirmedImport();
        $afterNewer = actionRows();

        rollBack();

        expect(actionRows())->toBe($afterNewer)->and($newer->fresh()->status)->toBe(ImportStatus::AwaitingMapping);
    });
});

describe('the commands', function () {
    it('builds with import:build --sync and rolls back with import:rollback --force', function () {
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');

        $this->artisan('import:build', ['import' => $this->s['import']->id, '--sync' => true])->assertSuccessful();
        expect($this->s['import']->fresh()->status)->toBe(ImportStatus::AwaitingReview)->and(Extract::count())->toBe(1);

        $this->artisan('import:rollback', ['import' => $this->s['import']->id, '--force' => true])->assertSuccessful();
        expect($this->s['import']->fresh()->status)->toBe(ImportStatus::RolledBack)->and(Extract::count())->toBe(0);
    });

    it('refuses an unknown import or an unconfirmed mapping', function () {
        $this->artisan('import:build', ['import' => 99999])->assertFailed();

        $this->s['import']->update(['mapping_confirmed_at' => null]);
        $this->artisan('import:build', ['import' => $this->s['import']->id, '--sync' => true])->assertFailed();
    });
});
