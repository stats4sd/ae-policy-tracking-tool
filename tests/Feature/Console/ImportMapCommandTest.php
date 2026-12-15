<?php

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Enums\ImportStatus;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\ImportCode;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\AtlasiProjectBuilder;
use Tests\Support\MappingFixtures;

beforeEach(fn () => MappingFixtures::seedReferenceData());

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/atlasti_*') ?: [] as $f) {
        @unlink($f);
    }
});

function stagedImport(): Import
{
    $import = MappingFixtures::import();
    MappingFixtures::code($import, '2.3_Assess agroecology contribution to FSN');
    MappingFixtures::code($import, '1.2_Enhance policy coherence & coordination');
    MappingFixtures::code($import, 'APIIS 3_Institutionalized');
    MappingFixtures::document($import, 'KEN Act 1', ['KEN_Acts']);
    MappingFixtures::document($import, 'KEN Other', ['KEN_Mixed']);
    test()->artisan('import:map', ['import' => $import->id, '--rerun' => true])->assertSuccessful();

    return $import;
}

it('shows the proposed mapping, what is unused and what blocks confirmation', function () {
    $import = stagedImport();

    expect(Artisan::call('import:map', ['import' => $import->id]))->toBe(0);
    $output = Artisan::output();

    expect($output)->toContain('3 codes: 2 matched, 1 suggested, 0 new, 0 not mapped.')
        ->and($output)->toContain('2.3_Assess agroecology contribution to FSN')
        ->and($output)->toContain('1.2_Enhance policy coherence & coordination: The name is close to default action 1.3')
        ->and($output)->toContain('20 would be removed')
        ->and($output)->toContain('Document types: Act 1, (none) 1')
        ->and($output)->toContain('1 thing blocks confirmation');
});

it('prints the same as JSON', function () {
    $import = stagedImport();

    Artisan::call('import:map', ['import' => $import->id, '--json' => true]);
    $data = json_decode(Artisan::output(), true);

    expect($data['import_id'])->toBe($import->id)->and($data['status'])->toBe('awaiting_mapping')->and($data['mapping_confirmed'])->toBeFalse()
        ->and($data['summary'])->toBe(['total' => 3, 'matched' => 2, 'suggested' => 1, 'new' => 0, 'unmapped' => 0])
        ->and($data['can_confirm'])->toBeFalse()
        ->and($data['codes'])->toHaveCount(3)
        ->and($data['codes'][1])->toMatchArray(['target' => 'priority_action', 'status' => 'suggested', 'proposed_code' => '1.2', 'default_action' => '1.3'])
        ->and($data['unused_actions']['removed_on_confirm'])->toHaveCount(20)
        ->and($data['document_types'])->toBe(['Act' => 1, '(none)' => 1])
        ->and($data['problems'])->toHaveCount(1);
});

it('says nothing blocks once every amber row is confirmed', function () {
    $import = stagedImport();
    ImportCode::where('import_id', $import->id)->update(['confirmed_at' => now()]);

    $this->artisan('import:map', ['import' => $import->id])->expectsOutputToContain('Nothing blocks confirmation.')->assertSuccessful();

    Artisan::call('import:map', ['import' => $import->id, '--json' => true]);
    expect(json_decode(Artisan::output(), true)['can_confirm'])->toBeTrue();
});

it('proposes the mapping again on request, and forgets edits', function () {
    $import = stagedImport();
    ImportCode::where('import_id', $import->id)->update(['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);

    $this->artisan('import:map', ['import' => $import->id, '--rerun' => true])->assertSuccessful();

    expect($import->codes()->where('target_type', ImportCodeTarget::Ignore)->count())->toBe(0);
});

it('refuses to propose again once the mapping is confirmed', function () {
    $import = stagedImport();
    $import->update(['mapping_confirmed_at' => now()]);

    $this->artisan('import:map', ['import' => $import->id, '--rerun' => true])->expectsOutputToContain('not yet confirmed')->assertFailed();
});

it('refuses to propose again for an import that is not waiting for its mapping', function () {
    $import = MappingFixtures::import(['status' => ImportStatus::Failed]);

    $this->artisan('import:map', ['import' => $import->id, '--rerun' => true])->assertFailed();
});

it('reports an unknown import', function () {
    $this->artisan('import:map', ['import' => 999])->expectsOutputToContain('There is no import #999')->assertFailed();
});

it('is told about the proposed mapping when a project is imported', function () {
    $assessment = Assessment::factory()->create();
    $path = AtlasiProjectBuilder::make()
        ->document('Doc A', ['Hello world. First page.'])
        ->code('2.3_Assess agroecology contribution to FSN')
        ->code('Unusual name')
        ->quotation('Doc A', 1, 1, 1, 5, codes: ['2.3_Assess agroecology contribution to FSN'])
        ->write();

    $this->artisan('import:run', ['format' => 'atlasti', 'path' => $path, 'assessment' => $assessment->id])
        ->expectsOutputToContain('Proposed mapping: 1 matched, 0 suggested, 0 new, 1 not mapped. Show it with: php artisan import:map')
        ->assertSuccessful();

    Artisan::call('import:run', ['format' => 'atlasti', 'path' => $path, 'assessment' => Assessment::factory()->create()->id, '--json' => true]);
    expect(json_decode(Artisan::output(), true)['mapping'])->toBe(['total' => 2, 'matched' => 1, 'suggested' => 0, 'new' => 0, 'unmapped' => 1]);
});
