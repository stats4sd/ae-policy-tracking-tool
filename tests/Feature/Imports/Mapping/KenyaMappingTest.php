<?php

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Enums\ImportStatus;
use App\Imports\ImportParseRunner;
use App\Imports\Mapping\ImportAutoMapper;
use App\Imports\Mapping\MappingConfirmer;
use App\Imports\Mapping\MappingPlanner;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\ImportCodeAlias;
use App\Models\ImportDocument;
use App\Models\ImportDocumentGroupAlias;
use App\Models\PriorityAction;
use Tests\Support\MappingFixtures;

/**
 * Auto-mapping and confirmation on the real Kenya project (spec 6.3 and 12). Runs only where the large file exists.
 * Set KENYA_ATLASTI to use another copy.
 */
function kenyaMappingPath(): ?string
{
    $path = getenv('KENYA_ATLASTI') ?: base_path('documents/Kenya 2026/Kenya_Policy Analysis_V3 (Beatrice Adoyo (2) 2026-10-05).atlasti');

    return is_file($path) ? $path : null;
}

function parseKenya(Assessment $assessment): Import
{
    $import = Import::factory()->create(['assessment_id' => $assessment->id, 'stored_path' => kenyaMappingPath(), 'content_hash' => null, 'source_project_id' => null, 'source_version' => null]);

    return app(ImportParseRunner::class)->run($import);
}

it('maps the Kenya code frame as the spec describes, confirms it, and maps a second project green from the aliases', function () {
    kenyaMappingPath() !== null || $this->markTestSkipped('The Kenya project file is not available.');

    MappingFixtures::seedReferenceData();
    $assessment = Assessment::factory()->create();
    $before = $assessment->priorityActions()->count();
    $keywordsBefore = $assessment->searchTerms()->count();
    expect($before)->toBe(22);

    $import = parseKenya($assessment);
    expect($import->status)->toBe(ImportStatus::AwaitingMapping);

    // "20 matched, 9 need a decision": 12 scores and Constraint, 7 priority actions matched, 7 suggested, 2 new.
    $summary = app(ImportAutoMapper::class)->summary($import);
    expect($summary)->toBe(['total' => 29, 'matched' => 20, 'suggested' => 7, 'new' => 2, 'unmapped' => 0]);

    $byName = fn (string $name) => ImportCode::where('import_id', $import->id)->where('name', 'like', $name.'%')->firstOrFail();
    $default = fn (ImportCode $c) => $c->defaultPriorityAction?->code;

    foreach (['1.1', '2.1', '2.2', '2.3', '3.1', '4.1', '5.2'] as $number) {
        $code = $byName($number.'_');
        expect($code->match_status)->toBe(ImportMatchStatus::Matched, $code->name)
            ->and($default($code))->toBe($number)->and($code->proposed_code)->toBe($number);
    }

    // Renumbered in Kenya: suggested, linked to the default with a different number, number as in Kenya.
    foreach ([['1.2_', '1.3'], ['3.2_', '3.5'], ['4.3_', '4.5'], ['5.1_', '1.4'], ['5.3_', '1.2']] as [$name, $defaultCode]) {
        $code = $byName($name);
        expect($code->match_status)->toBe(ImportMatchStatus::Suggested, $code->name)
            ->and($default($code))->toBe($defaultCode)->and($code->proposed_code)->toBe(substr($name, 0, 3));
    }

    // The two CFS_ codes have no number: they are offered the next free one in the recommendation of their default.
    $pesticides = $byName('CFS_Alternative');
    $sme = $byName('CFS_Investment');
    expect($pesticides->match_status)->toBe(ImportMatchStatus::Suggested)->and($default($pesticides))->toBe('3.2')->and($pesticides->proposed_code)->toBe('3.4')
        ->and($sme->match_status)->toBe(ImportMatchStatus::Suggested)->and($default($sme))->toBe('3.3')->and($sme->proposed_code)->toBe('3.5');

    foreach (['3.3_', '4.2_'] as $name) {
        $code = $byName($name);
        expect($code->match_status)->toBe(ImportMatchStatus::New, $code->name)->and($code->default_priority_action_id)->toBeNull()->and($code->proposed_code)->toBe(substr($name, 0, 3));
    }

    // Scores: the 4.1 to 4.3 sub-levels collapse to 4. Constraint is its own category.
    expect(ImportCode::where('import_id', $import->id)->where('name', 'like', 'APIIS%')->where('match_status', ImportMatchStatus::Matched)->count())->toBe(12);
    foreach (['APIIS 4.1', 'APIIS 4.2', 'APIIS 4.3', 'APIIS 4_'] as $name) {
        expect($byName($name)->score->score)->toBe(4);
    }
    expect($byName('APIIS -3')->score->score)->toBe(-3)
        ->and($byName('Constraint')->target_type)->toBe(ImportCodeTarget::Constraint)->and($byName('Constraint')->score->score)->toBeNull();

    // Documents: Acts and Policies have a type of that name. The combined group has none.
    $types = ImportDocument::where('import_id', $import->id)->with('documentType')->get()->groupBy(fn ($d) => $d->documentType?->name ?? '(none)')->map->count()->all();
    expect($types)->toEqual(['Act' => 38, 'Policy' => 19, '(none)' => 29]);

    // Nothing is confirmed yet: 9 rows need a decision, and the assessment is as it was.
    $plan = app(MappingPlanner::class)->plan($import);
    expect($plan->canConfirm())->toBeFalse()->and($plan->problems)->toHaveCount(9)
        ->and($assessment->priorityActions()->count())->toBe(22);

    // The person confirms every amber row, then the mapping.
    ImportCode::where('import_id', $import->id)->whereIn('match_status', ['suggested', 'new'])->update(['confirmed_at' => now()]);
    $plan = app(MappingPlanner::class)->plan($import);
    expect($plan->problems)->toBe([])
        ->and($plan->actions)->toHaveCount(16)
        ->and($plan->removals)->toHaveCount(8)
        ->and($plan->keptInUse)->toHaveCount(0);
    // The two renumbered actions that count towards another recommendation than their default (spec 6.3).
    $notices = collect($plan->notices)->pluck('message')->implode("\n");
    expect($notices)->toContain('5.1_Address root causes of inequality')->and($notices)->toContain('5.3_Harness market mechanisms in policies');

    $admin = MappingFixtures::assessmentAdmin($assessment);
    $result = app(MappingConfirmer::class)->confirm($import->fresh(), $admin);

    expect($result->updated)->toBe(14)->and($result->created)->toBe(2)->and($result->removed)->toBe(8);

    // After confirmation the assessment has the 16 priority actions, numbered as in Kenya, under the recommendation of their leading number.
    $actions = $assessment->priorityActions()->ordered()->get();
    expect($actions)->toHaveCount(16)
        ->and($actions->pluck('code')->all())->toBe(['1.1', '1.2', '2.1', '2.2', '2.3', '3.1', '3.2', '3.3', '3.4', '3.5', '4.1', '4.2', '4.3', '5.1', '5.2', '5.3'])
        ->and($actions->every(fn (PriorityAction $a) => $a->recommendation_id === (int) $a->code[0]))->toBeTrue();

    // The renumbered actions keep their default link and their keywords; created ones have none and carry the import.
    $kenya53 = $actions->firstWhere('code', '5.3');
    expect($kenya53->defaultPriorityAction->code)->toBe('1.2')->and($kenya53->short_name)->toBe('Harness market mechanisms in policies')
        ->and($kenya53->searchTerms()->count())->toBeGreaterThan(0)->and($kenya53->import_id)->toBeNull();
    $soil = $actions->firstWhere('code', '3.3');
    expect($soil->default_priority_action_id)->toBeNull()->and($soil->import_id)->toBe($import->id)->and($soil->searchTerms()->count())->toBe(0)
        ->and($soil->name)->toBe('Soil health & recycling');
    expect($assessment->searchTerms()->count())->toBeLessThan($keywordsBefore)
        ->and($assessment->searchTerms()->whereNotIn('priority_action_id', $actions->pluck('id'))->count())->toBe(0);

    // The snapshot has the assessment as it was, for roll back.
    $snapshot = $import->fresh()->priority_action_snapshot;
    expect($snapshot['priority_actions'])->toHaveCount(22)->and($snapshot['search_terms'])->toHaveCount($keywordsBefore)
        ->and(array_keys($snapshot['priority_actions'][0]))->not->toContain('code_and_short_name');

    // Every code is remembered (29), and the two document groups that have a type.
    expect(ImportCodeAlias::count())->toBe(29)->and(ImportDocumentGroupAlias::count())->toBe(2)
        ->and($import->fresh()->isMappingConfirmed())->toBeTrue()->and($import->fresh()->status)->toBe(ImportStatus::AwaitingMapping)
        ->and(ImportCode::where('import_id', $import->id)->whereNull('confirmed_at')->count())->toBe(0);

    // A second project with the same code frame, on another assessment: every code is green from the aliases.
    $second = Assessment::factory()->create();
    $again = parseKenya($second);
    $summary = app(ImportAutoMapper::class)->summary($again);
    expect($summary)->toBe(['total' => 29, 'matched' => 29, 'suggested' => 0, 'new' => 0, 'unmapped' => 0]);
    expect(ImportCode::where('import_id', $again->id)->where('target_type', 'priority_action')->where('name', 'like', '5.3_%')->first()->proposed_code)->toBe('5.3')
        ->and(ImportCode::where('import_id', $again->id)->where('name', 'like', 'CFS_Investment%')->first()->proposed_code)->toBe('3.5');
    // The aliases also gave the second import its document types, and left the first assessment alone.
    expect(ImportDocument::where('import_id', $again->id)->whereNotNull('document_type_id')->count())->toBe(57)
        ->and($assessment->priorityActions()->count())->toBe(16);

    $plan = app(MappingPlanner::class)->plan($again);
    expect($plan->problems)->toBe([]);
    $result = app(MappingConfirmer::class)->confirm($again, MappingFixtures::platformAdmin());
    expect($second->priorityActions()->count())->toBe(16)->and($result->created)->toBe(2);
});
