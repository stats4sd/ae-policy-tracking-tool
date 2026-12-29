<?php

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Imports\Mapping\ImportAutoMapper;
use App\Imports\Mapping\MappingPlanner;
use App\Models\DefaultPriorityAction;
use App\Models\Extract;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\Score;
use Tests\Support\MappingFixtures;

beforeEach(fn () => MappingFixtures::seedReferenceData());

/** A confirmed priority action code with the given proposal. */
function actionCode(Import $import, string $name, string $code, array $extra = []): ImportCode
{
    return MappingFixtures::code($import, $name, $extra + [
        'target_type' => ImportCodeTarget::PriorityAction,
        'match_status' => ImportMatchStatus::Matched,
        'proposed_code' => $code,
        'proposed_short_name' => 'Short '.$name,
        'proposed_name' => 'Full text of '.$name,
    ]);
}

function planOf(Import $import)
{
    return app(MappingPlanner::class)->plan($import->fresh());
}

function problemsOf(Import $import): string
{
    return implode("\n", planOf($import)->problemMessages());
}

it('has no problem for a mapped import, and names what it would do', function () {
    $import = MappingFixtures::import();
    $default = DefaultPriorityAction::where('code', '2.3')->first();
    actionCode($import, '2.3_Assess', '2.3', ['default_priority_action_id' => $default->id]);
    MappingFixtures::code($import, 'APIIS 2_Programmatic', ['target_type' => ImportCodeTarget::Score, 'match_status' => ImportMatchStatus::Matched, 'score_id' => Score::where('score', 2)->value('id')]);
    MappingFixtures::code($import, 'Ignored', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);

    $plan = planOf($import);

    expect($plan->problems)->toBe([])->and($plan->canConfirm())->toBeTrue()
        ->and($plan->actions)->toHaveCount(1)
        ->and($plan->actions[0]->existing->default_priority_action_id)->toBe(DefaultPriorityAction::where('code', '2.3')->value('id'))
        ->and($plan->actions[0]->proposedCode)->toBe('2.3')
        // The other 21 actions of the assessment are not used by any code.
        ->and($plan->removals)->toHaveCount(21);
});

it('blocks an import with no codes', function () {
    expect(problemsOf(MappingFixtures::import()))->toContain('no codes');
});

it('blocks a code nobody has decided and an amber row nobody confirmed', function () {
    $import = MappingFixtures::import();
    MappingFixtures::code($import, 'Mystery code');
    actionCode($import, 'Amber code', '1.1', ['match_status' => ImportMatchStatus::Suggested, 'match_reason' => 'Close to 1.3.']);
    actionCode($import, 'Another amber', '1.2', ['match_status' => ImportMatchStatus::New]);

    $problems = problemsOf($import);
    expect($problems)->toContain('Mystery code: choose what it becomes')
        ->and($problems)->toContain('Amber code: check the proposal and confirm it. Close to 1.3.')
        ->and($problems)->toContain('Another amber: check the proposal');

    // Confirming an amber row clears it. A green row needs nothing.
    ImportCode::where('name', 'Amber code')->update(['confirmed_at' => now()]);
    expect(problemsOf($import))->not->toContain('Amber code');
});

it('blocks a score or Constraint with no score chosen', function () {
    $import = MappingFixtures::import();
    MappingFixtures::code($import, 'A score', ['target_type' => ImportCodeTarget::Score, 'match_status' => ImportMatchStatus::Matched]);
    MappingFixtures::code($import, 'Constraint', ['target_type' => ImportCodeTarget::Constraint, 'match_status' => ImportMatchStatus::Matched]);

    expect(problemsOf($import))->toContain('A score: choose a score')->and(problemsOf($import))->toContain('Constraint: choose a score');
});

it('blocks a priority action code that is not a recommendation 1 to 5 and a number', function (?string $code) {
    $import = MappingFixtures::import();
    actionCode($import, 'The code', (string) $code);

    expect(problemsOf($import))->toContain('The code:');
})->with([[null], [''], ['6.1'], ['0.3'], ['abc'], ['1'], ['1.'], ['1.x'], ['1.99999']]);

it('accepts the codes 1.1 to 5.9999', function (string $code) {
    $import = MappingFixtures::import();
    actionCode($import, 'The code', $code);

    expect(problemsOf($import))->not->toContain('The code:');
})->with(['1.1', '5.12', '3.9999']);

it('blocks a missing short name', function () {
    $import = MappingFixtures::import();
    actionCode($import, 'No short name', '1.1', ['proposed_short_name' => '  ']);

    expect(problemsOf($import))->toContain('No short name: it needs a short name');
});

it('falls back to the short name when the full text is empty', function () {
    $import = MappingFixtures::import();
    actionCode($import, 'No text', '1.1', ['proposed_name' => null]);

    expect(planOf($import)->actions[0]->name)->toBe('Short No text');
});

it('blocks two codes with the same code, until one is merged into the other', function () {
    $import = MappingFixtures::import();
    $first = actionCode($import, 'First', '1.1');
    $second = actionCode($import, 'Second', '1.1');

    expect(problemsOf($import))->toContain('Second: the code 1.1 is also used by First');

    $second->update(['merge_into_import_code_id' => $first->id]);
    $plan = planOf($import);
    expect($plan->problems)->toBe([])->and($plan->actions)->toHaveCount(1)->and($plan->actions[0]->merged)->toHaveCount(1)
        ->and(collect($plan->notices)->pluck('message')->implode("\n"))->toContain('merged into First')->and(collect($plan->notices)->pluck('message')->implode("\n"))->toContain('(3 + 3)');
});

it('blocks a merge into something that is not a priority action code of the import', function () {
    $import = MappingFixtures::import();
    $score = MappingFixtures::code($import, 'A score', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);
    actionCode($import, 'Merged away', '1.1', ['merge_into_import_code_id' => $score->id]);
    $self = actionCode($import, 'Itself', '1.2');
    $self->update(['merge_into_import_code_id' => $self->id]);

    expect(problemsOf($import))->toContain('Merged away: it is merged into a code that is not a priority action')->and(problemsOf($import))->toContain('Itself: it is merged into a code that is not a priority action');
});

it('blocks two codes linked to the same default action, or to the same existing action', function () {
    $import = MappingFixtures::import();
    $default = DefaultPriorityAction::where('code', '2.3')->first();
    actionCode($import, 'First', '2.3', ['default_priority_action_id' => $default->id]);
    actionCode($import, 'Second', '2.4', ['default_priority_action_id' => $default->id]);

    expect(problemsOf($import))->toContain('Second: it is linked to the same default action (2.3) as First')
        ->and(problemsOf($import))->toContain('Second: it updates the same action as First');
});

it('uses an action chosen by hand, and falls back to the default link when it is gone', function () {
    $import = MappingFixtures::import();
    $mine = $import->assessment->priorityActions()->create(['code' => '1.9', 'name' => 'Hand made', 'short_name' => 'Hand made']);
    $code = actionCode($import, 'Chosen', '1.9', ['priority_action_id' => $mine->id]);

    expect(planOf($import)->actions[0]->existing->id)->toBe($mine->id);

    $mine->delete();
    $code->update(['priority_action_id' => null]);
    expect(planOf($import)->actions[0]->existing)->toBeNull();
});

it('removes unused actions, keeps the ones chosen, and keeps those in use', function () {
    $import = MappingFixtures::import();
    $assessment = $import->assessment;
    $mapped = $assessment->priorityActions()->where('code', '1.1')->first();
    $kept = $assessment->priorityActions()->where('code', '1.2')->first();
    $inUse = $assessment->priorityActions()->where('code', '1.3')->first();
    Extract::factory()->create()->syncPriorityActions([['priority_action_id' => $inUse->id]]);
    actionCode($import, 'Mapped', '1.1', ['priority_action_id' => $mapped->id]);
    $import->update(['kept_priority_action_ids' => [$kept->id]]);

    $plan = planOf($import);

    expect($plan->removals)->toHaveCount(19)
        ->and(collect($plan->removals)->pluck('id')->all())->not->toContain($kept->id, $inUse->id, $mapped->id)
        ->and(collect($plan->keptUnused)->pluck('id')->all())->toBe([$kept->id])
        ->and(collect($plan->keptInUse)->pluck('id')->all())->toBe([$inUse->id])
        ->and(collect($plan->notices)->pluck('message')->implode("\n"))->toContain('Priority action 1.3 is not used by any code');
});

it('blocks a code that would collide with an action that stays', function () {
    $import = MappingFixtures::import();
    $inUse = $import->assessment->priorityActions()->where('code', '1.3')->first();
    Extract::factory()->create()->syncPriorityActions([['priority_action_id' => $inUse->id]]);
    actionCode($import, 'Wants 1.3', '1.3', ['priority_action_id' => $import->assessment->priorityActions()->where('code', '1.1')->value('id')]);
    actionCode($import, 'Wants 1.4', '1.4');
    $import->update(['kept_priority_action_ids' => [$import->assessment->priorityActions()->where('code', '1.4')->value('id')]]);

    $problems = problemsOf($import);

    expect($problems)->toContain("Code 1.3 would belong to both 'Wants 1.3' and the existing action")
        ->and($problems)->toContain("Code 1.4 would belong to both 'Wants 1.4'");
});

it('lets two actions swap codes', function () {
    $import = MappingFixtures::import();
    $a = $import->assessment->priorityActions()->where('code', '1.2')->first();
    $b = $import->assessment->priorityActions()->where('code', '1.3')->first();
    actionCode($import, 'Was 1.2', '1.3', ['priority_action_id' => $a->id]);
    actionCode($import, 'Was 1.3', '1.2', ['priority_action_id' => $b->id]);

    expect(planOf($import)->problems)->toBe([]);
});

it('warns about a recommendation that differs from the default and a code group that disagrees, without blocking', function () {
    $import = MappingFixtures::import();
    $default = DefaultPriorityAction::where('code', '1.4')->first();
    actionCode($import, '5.1_Address root causes', '5.1', ['default_priority_action_id' => $default->id, 'group_names' => ['2. Measure progress']]);

    $plan = planOf($import);
    $notices = collect($plan->notices)->pluck('message')->implode("\n");

    expect($plan->problems)->toBe([])
        ->and($notices)->toContain('5.1 counts towards recommendation 5, but default action 1.4 it is linked to is under recommendation 1')
        ->and($notices)->toContain("its number (5.1) disagrees with its code group '2. Measure progress'");
});

it('plans what auto-mapping proposed for a small import once the amber rows are confirmed', function () {
    $import = MappingFixtures::import();
    MappingFixtures::code($import, '1.1_Integrate AE and RA in policies & plans');
    MappingFixtures::code($import, '1.2_Enhance policy coherence & coordination');
    app(ImportAutoMapper::class)->run($import);

    expect(planOf($import)->problems)->toHaveCount(1);
    ImportCode::where('import_id', $import->id)->update(['confirmed_at' => now()]);
    expect(planOf($import)->problems)->toBe([]);
});
