<?php

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Enums\ImportStatus;
use App\Imports\ImportParseRunner;
use App\Imports\Mapping\ImportAutoMapper;
use App\Models\DefaultPriorityAction;
use App\Models\Import;
use App\Models\ImportCodeAlias;
use App\Models\PriorityAction;
use App\Models\Score;
use Tests\Support\AtlasiProjectBuilder;
use Tests\Support\MappingFixtures;

beforeEach(fn () => MappingFixtures::seedReferenceData());

/** Stages the names as codes of a new import, maps them, and returns the codes by name. */
function mapCodes(array $names, ?Import $import = null, array $groups = []): array
{
    $import ??= MappingFixtures::import();
    foreach ($names as $name) {
        MappingFixtures::code($import, $name, groups: $groups[$name] ?? []);
    }
    app(ImportAutoMapper::class)->run($import);

    return $import->codes()->get()->keyBy('name')->all();
}

it('maps score codes by value, collapsing the sub-levels of 4', function () {
    $codes = mapCodes(['APIIS 1_Nominal', 'APIIS -2_Programmatically Regressive', 'APIIS 5_Exemplary', 'APIIS 4.2_Operationalized-Authority/Implemented', 'APIIS 4_Operationalized']);

    foreach ($codes as $code) {
        expect($code->target_type)->toBe(ImportCodeTarget::Score)->and($code->match_status)->toBe(ImportMatchStatus::Matched);
    }
    expect($codes['APIIS 1_Nominal']->score->score)->toBe(1)
        ->and($codes['APIIS -2_Programmatically Regressive']->score->score)->toBe(-2)
        ->and($codes['APIIS 5_Exemplary']->score->score)->toBe(5)
        ->and($codes['APIIS 4.2_Operationalized-Authority/Implemented']->score_id)->toBe($codes['APIIS 4_Operationalized']->score_id);
});

it('leaves a score value that does not exist, and Constraint without a Constraint score, for a person', function () {
    $codes = mapCodes(['APIIS 9_Beyond the scale', 'Constraint']);

    expect($codes['APIIS 9_Beyond the scale']->match_status)->toBe(ImportMatchStatus::Unmapped)
        ->and($codes['APIIS 9_Beyond the scale']->target_type)->toBe(ImportCodeTarget::Unmapped)
        ->and($codes['APIIS 9_Beyond the scale']->match_reason)->toContain('No score has the value 9')
        ->and($codes['Constraint']->target_type)->toBe(ImportCodeTarget::Constraint)
        ->and($codes['Constraint']->score->score)->toBeNull();

    Score::query()->delete();
    $import = MappingFixtures::import();
    $codes = mapCodes(['APIIS 1_Nominal', 'Constraint'], $import);
    expect($codes['Constraint']->match_status)->toBe(ImportMatchStatus::Unmapped)->and($codes['Constraint']->match_reason)->toContain('no Constraint row')
        ->and($codes['APIIS 1_Nominal']->match_status)->toBe(ImportMatchStatus::Unmapped);
});

it('leaves a name that looks like nothing known unmapped', function () {
    $codes = mapCodes(['Something else entirely']);

    expect($codes['Something else entirely']->match_status)->toBe(ImportMatchStatus::Unmapped)
        ->and($codes['Something else entirely']->target_type)->toBe(ImportCodeTarget::Unmapped)
        ->and($codes['Something else entirely']->match_reason)->toContain('does not look like');
});

it('shows a priority action green only when the number and the name both agree', function () {
    $codes = mapCodes([
        '2.3_Assess agroecology contribution to FSN',
        // The number of default 1.2 with a name about something else: never green, never linked.
        '1.2_Totally different words about soil carbon',
    ]);

    $green = $codes['2.3_Assess agroecology contribution to FSN'];
    expect($green->match_status)->toBe(ImportMatchStatus::Matched)
        ->and($green->defaultPriorityAction->code)->toBe('2.3')
        ->and($green->proposed_code)->toBe('2.3')
        ->and($green->proposed_short_name)->toBe('Assess agroecology contribution to FSN')
        ->and($green->proposed_name)->toBe($green->defaultPriorityAction->name)
        ->and(PriorityAction::find($green->priority_action_id)->default_priority_action_id)->toBe($green->default_priority_action_id)
        ->and(PriorityAction::find($green->priority_action_id)->assessment_id)->toBe(Import::find($green->import_id)->assessment_id);

    $numberOnly = $codes['1.2_Totally different words about soil carbon'];
    expect($numberOnly->match_status)->toBe(ImportMatchStatus::New)
        ->and($numberOnly->default_priority_action_id)->toBeNull()
        ->and($numberOnly->priority_action_id)->toBeNull()
        ->and($numberOnly->proposed_code)->toBe('1.2')
        ->and($numberOnly->proposed_name)->toBe('Totally different words about soil carbon');
});

it('suggests the default action with a similar name when the number differs', function () {
    $codes = mapCodes(['1.2_Enhance policy coherence & coordination']);

    $code = $codes['1.2_Enhance policy coherence & coordination'];
    expect($code->match_status)->toBe(ImportMatchStatus::Suggested)
        ->and($code->defaultPriorityAction->code)->toBe('1.3')
        ->and($code->proposed_code)->toBe('1.2')
        ->and($code->match_reason)->toContain('1.3')->and($code->match_reason)->toContain('the number differs');
});

it('offers a code without a number the next free number in the recommendation', function () {
    $codes = mapCodes([
        '3.1_Diversified production & healthy diets',
        'CFS_Alternative to chemical pesticides',
        'CFS_Investment in SMEs',
        // Nothing matches, but the code group names recommendation 2.
        'CFS_Totally unmatched thing',
        // Nothing matches and there is no group: the person has to give a number.
        'CFS_Another unmatched thing',
    ], groups: ['CFS_Totally unmatched thing' => ['2. Measure progress through holistic frameworks']]);

    expect($codes['CFS_Alternative to chemical pesticides']->proposed_code)->toBe('3.2')
        ->and($codes['CFS_Alternative to chemical pesticides']->match_reason)->toContain('has no number')
        ->and($codes['CFS_Investment in SMEs']->proposed_code)->toBe('3.3')
        ->and($codes['CFS_Totally unmatched thing']->proposed_code)->toBe('2.1')
        ->and($codes['CFS_Totally unmatched thing']->match_status)->toBe(ImportMatchStatus::New)
        ->and($codes['CFS_Another unmatched thing']->proposed_code)->toBeNull();
});

it('never links two codes to the same default action', function () {
    $codes = mapCodes(['2.3_Assess agroecology contribution to FSN', '9.9_Assess agroecology contribution to FSN']);

    expect($codes['2.3_Assess agroecology contribution to FSN']->defaultPriorityAction->code)->toBe('2.3')
        ->and($codes['9.9_Assess agroecology contribution to FSN']->default_priority_action_id)->toBeNull()
        ->and($codes['9.9_Assess agroecology contribution to FSN']->match_status)->toBe(ImportMatchStatus::New);
});

it('does not point at an action the assessment no longer has', function () {
    $import = MappingFixtures::import();
    $import->assessment->priorityActions()->where('default_priority_action_id', DefaultPriorityAction::where('code', '2.3')->value('id'))->delete();

    $codes = mapCodes(['2.3_Assess agroecology contribution to FSN'], $import);

    expect($codes['2.3_Assess agroecology contribution to FSN']->defaultPriorityAction->code)->toBe('2.3')
        ->and($codes['2.3_Assess agroecology contribution to FSN']->priority_action_id)->toBeNull();
});

it('reads a confirmed alias as green, with the code and names it was confirmed with', function () {
    $other = MappingFixtures::import();
    ImportCodeAlias::create([
        'normalised_name' => '7.7_custom name',
        'target_type' => ImportCodeTarget::PriorityAction,
        'default_priority_action_id' => DefaultPriorityAction::where('code', '2.2')->value('id'),
        'links_to_default' => true,
        'code' => '2.2', 'short_name' => 'Our short name', 'name' => 'Our full text',
        'source_import_id' => $other->id,
    ]);
    ImportCodeAlias::create(['normalised_name' => '8.8_brand new', 'target_type' => ImportCodeTarget::PriorityAction, 'links_to_default' => false, 'code' => '4.9', 'short_name' => 'Brand new', 'name' => 'Brand new action']);
    ImportCodeAlias::create(['normalised_name' => 'skip me', 'target_type' => ImportCodeTarget::Ignore]);
    ImportCodeAlias::create(['normalised_name' => 'my score', 'target_type' => ImportCodeTarget::Score, 'score_id' => Score::where('score', 3)->value('id')]);

    $codes = mapCodes(['7.7_Custom   NAME', '8.8_Brand New', 'Skip me', 'My score']);

    $linked = $codes['7.7_Custom   NAME'];
    expect($linked->match_status)->toBe(ImportMatchStatus::Matched)
        ->and($linked->defaultPriorityAction->code)->toBe('2.2')
        ->and($linked->proposed_code)->toBe('2.2')->and($linked->proposed_short_name)->toBe('Our short name')->and($linked->proposed_name)->toBe('Our full text')
        ->and(PriorityAction::find($linked->priority_action_id)->default_priority_action_id)->toBe($linked->default_priority_action_id)
        ->and($linked->match_reason)->toContain("import #{$other->id}");

    expect($codes['8.8_Brand New']->match_status)->toBe(ImportMatchStatus::Matched)
        ->and($codes['8.8_Brand New']->default_priority_action_id)->toBeNull()->and($codes['8.8_Brand New']->proposed_code)->toBe('4.9')
        ->and($codes['Skip me']->target_type)->toBe(ImportCodeTarget::Ignore)->and($codes['Skip me']->match_status)->toBe(ImportMatchStatus::Matched)
        ->and($codes['My score']->target_type)->toBe(ImportCodeTarget::Score)->and($codes['My score']->score->score)->toBe(3);
});

it('shows an alias whose default action was deleted as a new action to check', function () {
    $default = DefaultPriorityAction::where('code', '2.2')->first();
    ImportCodeAlias::create([
        'normalised_name' => '7.7_custom name', 'target_type' => ImportCodeTarget::PriorityAction, 'default_priority_action_id' => $default->id,
        'links_to_default' => true, 'code' => '2.2', 'short_name' => 'Ours', 'name' => 'Ours in full',
    ]);
    $default->delete(); // the foreign key sets the alias link to null

    $codes = mapCodes(['7.7_Custom name']);

    expect($codes['7.7_Custom name']->match_status)->toBe(ImportMatchStatus::New)
        ->and($codes['7.7_Custom name']->default_priority_action_id)->toBeNull()
        ->and($codes['7.7_Custom name']->proposed_code)->toBe('2.2')
        ->and($codes['7.7_Custom name']->match_reason)->toContain('no longer exists');
});

it('falls back to the name when an alias points at a score that is gone', function () {
    ImportCodeAlias::create(['normalised_name' => 'apiis 1_nominal', 'target_type' => ImportCodeTarget::Score, 'score_id' => null]);

    $codes = mapCodes(['APIIS 1_Nominal']);

    expect($codes['APIIS 1_Nominal']->match_status)->toBe(ImportMatchStatus::Matched)->and($codes['APIIS 1_Nominal']->score->score)->toBe(1);
});

it('starts from scratch when it runs again, and forgets edits that were not confirmed', function () {
    $import = MappingFixtures::import();
    $codes = mapCodes(['2.3_Assess agroecology contribution to FSN'], $import);
    $codes['2.3_Assess agroecology contribution to FSN']->update(['proposed_code' => '4.4', 'confirmed_at' => now(), 'target_type' => ImportCodeTarget::Ignore]);
    $import->update(['kept_priority_action_ids' => [1, 2]]);

    app(ImportAutoMapper::class)->run($import->fresh());

    $code = $import->codes()->first();
    expect($code->proposed_code)->toBe('2.3')->and($code->target_type)->toBe(ImportCodeTarget::PriorityAction)->and($code->confirmed_at)->toBeNull()
        ->and($import->fresh()->kept_priority_action_ids)->toBeNull();
});

it('refuses to run for an import that is not waiting for its mapping or is confirmed', function () {
    $uploaded = MappingFixtures::import(['status' => ImportStatus::Uploaded]);
    $confirmed = MappingFixtures::import(['mapping_confirmed_at' => now()]);

    expect(fn () => app(ImportAutoMapper::class)->run($uploaded))->toThrow(LogicException::class)
        ->and(fn () => app(ImportAutoMapper::class)->run($confirmed))->toThrow(LogicException::class, 'not yet confirmed');
});

it('proposes a mapping as part of the parse stage', function () {
    $project = AtlasiProjectBuilder::make()
        ->document('Doc A', ['Some text on the first page.'])
        ->code('1.1_Integrate AE and RA in policies & plans')
        ->code('APIIS 2_Programmatic')
        ->code('Constraint')
        ->code('Unusual name')
        ->quotation('Doc A', 1, 1, 1, 5, codes: ['1.1_Integrate AE and RA in policies & plans', 'APIIS 2_Programmatic']);
    $import = Import::factory()->create(['stored_path' => $project->write(), 'content_hash' => null, 'source_project_id' => null, 'source_version' => null]);

    $import = app(ImportParseRunner::class)->run($import);

    $codes = $import->codes()->get()->keyBy('name');
    expect($import->status)->toBe(ImportStatus::AwaitingMapping)
        ->and($codes['1.1_Integrate AE and RA in policies & plans']->match_status)->toBe(ImportMatchStatus::Matched)
        ->and($codes['APIIS 2_Programmatic']->score->score)->toBe(2)
        ->and($codes['Constraint']->target_type)->toBe(ImportCodeTarget::Constraint)
        ->and($codes['Unusual name']->match_status)->toBe(ImportMatchStatus::Unmapped);
});
