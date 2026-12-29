<?php

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Enums\ImportStatus;
use App\Imports\Exceptions\MappingNotConfirmable;
use App\Imports\Mapping\MappingConfirmer;
use App\Models\Assessment;
use App\Models\DefaultPriorityAction;
use App\Models\DocumentType;
use App\Models\Extract;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\ImportCodeAlias;
use App\Models\ImportDocumentGroupAlias;
use App\Models\PriorityAction;
use App\Models\Score;
use App\Models\SearchTerm;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\MappingFixtures;

beforeEach(function () {
    MappingFixtures::seedReferenceData();
    $this->import = MappingFixtures::import();
    $this->assessment = $this->import->assessment;
    $this->admin = MappingFixtures::assessmentAdmin($this->assessment);
});

/** Maps a priority action code to the assessment's own action with this code. */
function mapTo(Import $import, string $existingCode, string $name, string $newCode, array $extra = []): ImportCode
{
    $action = $import->assessment->priorityActions()->where('code', $existingCode)->firstOrFail();

    return MappingFixtures::code($import, $name, $extra + [
        'target_type' => ImportCodeTarget::PriorityAction,
        'match_status' => ImportMatchStatus::Matched,
        'proposed_code' => $newCode,
        'proposed_short_name' => 'Short '.$name,
        'proposed_name' => 'Full '.$name,
        'default_priority_action_id' => $action->default_priority_action_id,
        'priority_action_id' => $action->id,
    ]);
}

function confirm(Import $import, ?User $by = null)
{
    return app(MappingConfirmer::class)->confirm($import->fresh(), $by ?? test()->admin);
}

it('renames an action in place and keeps its keywords', function () {
    $action = $this->assessment->priorityActions()->where('code', '1.1')->first();
    $keywords = $action->searchTerms()->count();
    expect($keywords)->toBeGreaterThan(0);
    mapTo($this->import, '1.1', 'Kenya one', '1.1');

    $result = confirm($this->import);

    $action->refresh();
    expect($result->updated)->toBe(1)->and($result->created)->toBe(0)
        ->and($action->short_name)->toBe('Short Kenya one')->and($action->name)->toBe('Full Kenya one')
        ->and($action->searchTerms()->count())->toBe($keywords)
        ->and($action->default_priority_action_id)->not->toBeNull()
        ->and($action->import_id)->toBeNull();
});

it('lets two actions swap codes, and moves an action to another recommendation', function () {
    $a = $this->assessment->priorityActions()->where('code', '1.2')->first();
    $b = $this->assessment->priorityActions()->where('code', '1.3')->first();
    $c = $this->assessment->priorityActions()->where('code', '1.4')->first();
    mapTo($this->import, '1.2', 'Was 1.2', '1.3');
    mapTo($this->import, '1.3', 'Was 1.3', '1.2');
    mapTo($this->import, '1.4', 'Was 1.4', '5.1');

    confirm($this->import);

    expect($a->fresh()->code)->toBe('1.3')->and($b->fresh()->code)->toBe('1.2')
        ->and($c->fresh()->code)->toBe('5.1')->and($c->fresh()->recommendation_id)->toBe(5)->and($c->fresh()->number)->toBe(1);
});

it('creates an action that no default matches, with no keywords, marked with the import', function () {
    MappingFixtures::code($this->import, '3.3_Soil health & recycling', [
        'target_type' => ImportCodeTarget::PriorityAction, 'match_status' => ImportMatchStatus::New, 'confirmed_at' => now(),
        'proposed_code' => '3.9', 'proposed_short_name' => 'Soil health & recycling', 'proposed_name' => 'Soil health & recycling',
    ]);

    $result = confirm($this->import);

    $created = $this->assessment->priorityActions()->where('code', '3.9')->first();
    expect($result->created)->toBe(1)
        ->and($created->import_id)->toBe($this->import->id)->and($created->default_priority_action_id)->toBeNull()
        ->and($created->recommendation_id)->toBe(3)->and($created->searchTerms()->count())->toBe(0)
        ->and($this->import->codes()->first()->priority_action_id)->toBe($created->id);
});

it('creates an action linked to a default the assessment lost, and gives it the default keywords again', function () {
    $default = DefaultPriorityAction::where('code', '2.3')->first();
    $this->assessment->priorityActions()->where('default_priority_action_id', $default->id)->first()->searchTerms()->delete();
    $this->assessment->priorityActions()->where('default_priority_action_id', $default->id)->delete();
    MappingFixtures::code($this->import, '2.3_Assess', [
        'target_type' => ImportCodeTarget::PriorityAction, 'match_status' => ImportMatchStatus::Matched,
        'proposed_code' => '2.3', 'proposed_short_name' => 'Assess', 'proposed_name' => 'Assess in full', 'default_priority_action_id' => $default->id,
    ]);

    confirm($this->import);

    $created = $this->assessment->priorityActions()->where('code', '2.3')->first();
    expect($created->default_priority_action_id)->toBe($default->id)->and($created->import_id)->toBe($this->import->id)
        ->and($created->searchTerms()->count())->toBe($default->defaultSearchTerms()->count())->and($default->defaultSearchTerms()->count())->toBeGreaterThan(0);
});

it('removes the actions nobody uses with their keywords, but keeps the ones in use and the ones chosen', function () {
    $mapped = mapTo($this->import, '1.1', 'Mapped', '1.1');
    $keep = $this->assessment->priorityActions()->where('code', '1.2')->first();
    $inUse = $this->assessment->priorityActions()->where('code', '1.3')->first();
    Extract::factory()->create()->syncPriorityActions([['priority_action_id' => $inUse->id]]);
    $this->import->update(['kept_priority_action_ids' => [$keep->id]]);
    $gone = $this->assessment->priorityActions()->where('code', '2.1')->first();
    $goneKeywords = $gone->searchTerms()->pluck('id')->all();
    expect($goneKeywords)->not->toBe([]);

    $result = confirm($this->import);

    expect($result->removed)->toBe(19)->and($result->keptInUse)->toBe(1)
        ->and($this->assessment->priorityActions()->pluck('code')->sort()->values()->all())->toBe(['1.1', '1.2', '1.3'])
        ->and(PriorityAction::whereKey($gone->id)->exists())->toBeFalse()
        ->and(SearchTerm::whereIn('id', $goneKeywords)->count())->toBe(0)
        ->and($keep->searchTerms()->count())->toBeGreaterThan(0);
});

it('does not touch another assessment', function () {
    $other = Assessment::factory()->create();
    $before = $other->priorityActions()->pluck('code', 'id')->all();
    $keywords = $other->searchTerms()->count();
    mapTo($this->import, '1.1', 'Mapped', '1.1');

    confirm($this->import);

    expect($other->priorityActions()->pluck('code', 'id')->all())->toBe($before)->and($other->searchTerms()->count())->toBe($keywords);
});

it('gives a merged code the action of the code it merges into', function () {
    $main = mapTo($this->import, '1.1', 'Main', '1.1');
    $merged = MappingFixtures::code($this->import, 'Merged', [
        'target_type' => ImportCodeTarget::PriorityAction, 'match_status' => ImportMatchStatus::Matched, 'merge_into_import_code_id' => $main->id,
        'proposed_code' => '1.1', 'proposed_short_name' => 'x', 'proposed_name' => 'x',
    ]);

    confirm($this->import);

    $action = $this->assessment->priorityActions()->where('code', '1.1')->first();
    expect($main->fresh()->priority_action_id)->toBe($action->id)->and($merged->fresh()->priority_action_id)->toBe($action->id)
        // A merge is a decision about this project, so the merged code is not remembered.
        ->and(ImportCodeAlias::where('normalised_name', 'merged')->exists())->toBeFalse();
});

it('records who confirmed every code and when', function () {
    $amber = MappingFixtures::code($this->import, 'Amber', [
        'target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::New, 'confirmed_at' => now()->subDay(), 'confirmed_by_id' => $this->admin->id,
    ]);
    $green = MappingFixtures::code($this->import, 'Green', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);
    $other = MappingFixtures::platformAdmin();

    confirm($this->import, $other);

    expect($green->fresh()->confirmed_by_id)->toBe($other->id)->and($green->fresh()->confirmed_at)->not->toBeNull()
        ->and($amber->fresh()->confirmed_by_id)->toBe($this->admin->id)->and($amber->fresh()->confirmed_at->isYesterday())->toBeTrue()
        ->and($this->import->fresh()->mapping_confirmed_at)->not->toBeNull()
        // The build stage takes over from here (spec 6.4).
        ->and($this->import->fresh()->status)->toBe(ImportStatus::AwaitingMapping);
});

it('stores the assessment as it was, so that roll back can restore it', function () {
    mapTo($this->import, '1.1', 'Mapped', '4.1');
    $before = $this->assessment->priorityActions()->orderBy('id')->get();
    $keywords = $this->assessment->searchTerms()->count();

    confirm($this->import);

    $snapshot = $this->import->fresh()->priority_action_snapshot;
    expect($snapshot['priority_actions'])->toHaveCount($before->count())
        ->and(array_column($snapshot['priority_actions'], 'code'))->toBe($before->pluck('code')->all())
        ->and(array_column($snapshot['priority_actions'], 'id'))->toBe($before->pluck('id')->all())
        ->and($snapshot['search_terms'])->toHaveCount($keywords)
        ->and($snapshot['taken_at'])->toBeString()
        // Columns the database computes cannot be written back, so they are not stored.
        ->and($snapshot['priority_actions'][0])->not->toHaveKeys(['code_and_name', 'code_and_short_name'])
        ->and($snapshot['priority_actions'][0])->toHaveKeys(['id', 'assessment_id', 'recommendation_id', 'default_priority_action_id', 'code', 'number', 'name', 'short_name'])
        ->and($snapshot['search_terms'][0])->toHaveKeys(['id', 'assessment_id', 'priority_action_id', 'phrase']);
});

it('remembers every confirmed code as an alias, with the choices that were made', function () {
    mapTo($this->import, '1.2', 'Kenya 1.2 Coherence', '1.3');
    MappingFixtures::code($this->import, 'New one', [
        'target_type' => ImportCodeTarget::PriorityAction, 'match_status' => ImportMatchStatus::New, 'confirmed_at' => now(),
        'proposed_code' => '3.9', 'proposed_short_name' => 'New short', 'proposed_name' => 'New full',
    ]);
    MappingFixtures::code($this->import, 'APIIS 2_Programmatic', ['target_type' => ImportCodeTarget::Score, 'match_status' => ImportMatchStatus::Matched, 'score_id' => Score::where('score', 2)->value('id')]);
    MappingFixtures::code($this->import, 'Constraint', ['target_type' => ImportCodeTarget::Constraint, 'match_status' => ImportMatchStatus::Matched, 'score_id' => Score::whereNull('score')->value('id')]);
    MappingFixtures::code($this->import, 'Dropped', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);

    confirm($this->import);

    $default = DefaultPriorityAction::where('code', '1.2')->first();
    $linked = ImportCodeAlias::where('normalised_name', 'kenya 1.2 coherence')->first();
    $new = ImportCodeAlias::where('normalised_name', 'new one')->first();
    expect(ImportCodeAlias::count())->toBe(5)
        ->and($linked->target_type)->toBe(ImportCodeTarget::PriorityAction)->and($linked->default_priority_action_id)->toBe($default->id)->and($linked->links_to_default)->toBeTrue()
        ->and($linked->code)->toBe('1.3')->and($linked->short_name)->toBe('Short Kenya 1.2 Coherence')->and($linked->name)->toBe('Full Kenya 1.2 Coherence')
        ->and($linked->source_import_id)->toBe($this->import->id)
        ->and($new->default_priority_action_id)->toBeNull()->and($new->links_to_default)->toBeFalse()->and($new->code)->toBe('3.9')
        ->and(ImportCodeAlias::where('normalised_name', 'apiis 2_programmatic')->first()->score_id)->toBe(Score::where('score', 2)->value('id'))
        ->and(ImportCodeAlias::where('normalised_name', 'constraint')->first()->target_type)->toBe(ImportCodeTarget::Constraint)
        ->and(ImportCodeAlias::where('normalised_name', 'dropped')->first()->target_type)->toBe(ImportCodeTarget::Ignore);
});

it('updates an alias that was confirmed before instead of adding a second one', function () {
    ImportCodeAlias::create(['normalised_name' => 'dropped', 'target_type' => ImportCodeTarget::PriorityAction, 'code' => '1.1', 'short_name' => 'old', 'name' => 'old']);
    MappingFixtures::code($this->import, 'DROPPED', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);

    confirm($this->import);

    expect(ImportCodeAlias::count())->toBe(1)->and(ImportCodeAlias::first()->target_type)->toBe(ImportCodeTarget::Ignore)->and(ImportCodeAlias::first()->code)->toBeNull();
});

it('remembers a document group only when every document of it has the same type', function () {
    $act = DocumentType::where('name', 'Act')->value('id');
    $policy = DocumentType::where('name', 'Policy')->value('id');
    MappingFixtures::document($this->import, 'A1', ['KEN_Acts'], ['document_type_id' => $act]);
    MappingFixtures::document($this->import, 'A2', ['KEN_Acts'], ['document_type_id' => $act]);
    MappingFixtures::document($this->import, 'P1', ['KEN_Policies'], ['document_type_id' => $policy]);
    MappingFixtures::document($this->import, 'P2', ['KEN_Policies'], ['document_type_id' => null]);
    MappingFixtures::document($this->import, 'S1', ['KEN_Strategies'], ['document_type_id' => null]);
    MappingFixtures::document($this->import, 'X1', ['KEN_Skipped'], ['document_type_id' => $act, 'include' => false]);
    MappingFixtures::code($this->import, 'Dropped', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);

    confirm($this->import);

    expect(ImportDocumentGroupAlias::pluck('document_type_id', 'normalised_name')->all())->toBe(['act' => $act]);
});

it('only lets an assessment admin or a platform admin confirm', function () {
    mapTo($this->import, '1.1', 'Mapped', '1.1');
    $member = User::factory()->create();
    $this->assessment->members()->attach($member->id, ['is_admin' => false]);
    $outsider = User::factory()->create();
    $adminOfAnother = MappingFixtures::assessmentAdmin(Assessment::factory()->create());

    foreach ([$member, $outsider, $adminOfAnother] as $user) {
        expect(fn () => confirm($this->import, $user))->toThrow(AuthorizationException::class);
    }
    expect($this->import->fresh()->isMappingConfirmed())->toBeFalse()->and($this->assessment->priorityActions()->count())->toBe(22);

    confirm($this->import, MappingFixtures::platformAdmin());

    expect($this->import->fresh()->isMappingConfirmed())->toBeTrue();
});

it('changes nothing when the mapping has a problem, and says what it is', function () {
    mapTo($this->import, '1.1', 'Mapped', '1.1');
    MappingFixtures::code($this->import, 'Undecided');
    $codes = $this->assessment->priorityActions()->orderBy('id')->pluck('code', 'id')->all();

    try {
        confirm($this->import);
        $this->fail('Expected the mapping to be refused.');
    } catch (MappingNotConfirmable $e) {
        expect($e->getMessage())->toContain('1 problem')->and($e->getMessage())->toContain('Undecided: choose what it becomes')
            ->and($e->plan->problems)->toHaveCount(1);
    }

    expect($this->assessment->priorityActions()->orderBy('id')->pluck('code', 'id')->all())->toBe($codes)
        ->and($this->import->fresh()->isMappingConfirmed())->toBeFalse()->and($this->import->fresh()->priority_action_snapshot)->toBeNull()
        ->and(ImportCodeAlias::count())->toBe(0);
});

it('is undone entirely when something fails half way', function () {
    mapTo($this->import, '1.1', 'Mapped', '4.1');
    $codes = $this->assessment->priorityActions()->orderBy('id')->pluck('code', 'id')->all();
    // The second write of an alias fails: the first changes must not survive.
    ImportCodeAlias::creating(fn () => throw new RuntimeException('disk full'));

    expect(fn () => confirm($this->import))->toThrow(RuntimeException::class, 'disk full');

    expect($this->assessment->priorityActions()->orderBy('id')->pluck('code', 'id')->all())->toBe($codes)
        ->and($this->import->fresh()->isMappingConfirmed())->toBeFalse()->and($this->import->fresh()->priority_action_snapshot)->toBeNull();
});

it('cannot be confirmed twice, or for an import that is not waiting for its mapping', function () {
    mapTo($this->import, '1.1', 'Mapped', '1.1');
    confirm($this->import);

    expect(fn () => confirm($this->import))->toThrow(LogicException::class, 'already confirmed');

    $uploaded = MappingFixtures::import(['status' => ImportStatus::Uploaded], $this->assessment);
    expect(fn () => confirm($uploaded))->toThrow(LogicException::class, 'uploaded');
});
