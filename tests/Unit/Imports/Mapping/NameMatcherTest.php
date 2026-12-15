<?php

use App\Imports\Mapping\NameMatcher;

it('reads the number and the name of a code', function () {
    expect(NameMatcher::number('4.3_CFS-Horizontal knowledge sharing'))->toBe('4.3')
        ->and(NameMatcher::number('12.10 _x'))->toBe('12.10')
        ->and(NameMatcher::number('CFS_Investment in SMEs'))->toBeNull()
        ->and(NameMatcher::number('APIIS 4.1_Operationalized-Financed'))->toBeNull()
        ->and(NameMatcher::withoutPrefix('4.3_CFS-Horizontal knowledge sharing'))->toBe('CFS-Horizontal knowledge sharing')
        ->and(NameMatcher::withoutPrefix('CFS_Investment in SMEs'))->toBe('Investment in SMEs')
        ->and(NameMatcher::withoutPrefix('cfs _ Investment'))->toBe('Investment')
        ->and(NameMatcher::withoutPrefix('No prefix here'))->toBe('No prefix here');
});

it('keys an alias on the exact name ignoring case and spacing', function () {
    expect(NameMatcher::aliasKey("  1.1_Integrate   AE\tand RA "))->toBe('1.1_integrate ae and ra')
        ->and(NameMatcher::aliasKey('Constraint'))->toBe(NameMatcher::aliasKey('constraint'))
        ->and(NameMatcher::aliasKey('1.1_A'))->not->toBe(NameMatcher::aliasKey('1.2_A'));
});

it('keys a document group on its singular words without the country prefix', function (string $group, string $key) {
    expect(NameMatcher::groupKey($group))->toBe($key);
})->with([
    ['KEN_Acts', 'act'],
    ['KEN_Policies', 'policy'],
    ['Act', 'act'],
    ['Policies', 'policy'],
    ['KEN_Strategies, Plans and Constitution', 'strategy plan and constitution'],
    ['Constitution', 'constitution'],
    ['Business', 'business'],
    ['', ''],
]);

it('reduces words to stems and drops stop words', function () {
    expect(NameMatcher::words('Policies & plans of the AE'))->toBe(['policy', 'plan', 'agroeco'])
        ->and(NameMatcher::words('investment investments'))->toBe(['investm'])
        ->and(NameMatcher::words('and the of'))->toBe([]);
});

// The label of a source code against the short name and the full text of a default action.
it('scores the same action high and an unrelated one low', function () {
    $short = 'Promote integration of AE approaches in policies and plans';
    $full = 'Promote the integration of agroecological approaches in policies and plans that address agriculture and food system challenges.';

    expect(NameMatcher::similarity('Integrate AE and RA in policies & plans', $short, $full))->toBeGreaterThan(0.7)
        ->and(NameMatcher::similarity('Soil health & recycling', $short, $full))->toBe(0.0);
});

it('needs two words in common, not one', function () {
    // "policy" is the only shared word.
    expect(NameMatcher::similarity('Policy review', 'Policy coherence', 'Enhance policy coherence across sectors'))->toBe(0.0)
        // A label of one word may match on that word.
        ->and(NameMatcher::similarity('Coherence', 'Policy coherence', 'Enhance policy coherence across sectors'))->toBeGreaterThan(0.0)
        ->and(NameMatcher::similarity('', 'x', 'y'))->toBe(0.0);
});

// The pairs the Kenya project and the default list produce (spec 5.3). The thresholds in config/imports.php must keep
// them on the right side: same number needs 0.45, a different number needs 0.6.
it('separates the Kenya pairs that should match from those that should not', function (string $label, string $short, string $full, string $side) {
    $similarity = NameMatcher::similarity($label, $short, $full);

    match ($side) {
        'matched' => expect($similarity)->toBeGreaterThanOrEqual(0.45),
        'suggested' => expect($similarity)->toBeGreaterThanOrEqual(0.6),
        'new' => expect($similarity)->toBeLessThan(0.6),
    };
})->with([
    'same number, loose wording (5.2)' => ['Inclusive participation in decision-making', 'Participation of marginalized and vulnerable groups', 'Ensure participation of marginalized and vulnerable groups at all levels of decision-making in the food system', 'matched'],
    'renumbered (5.1 to default 1.4)' => ['Address root causes of inequality', 'Strengthen policies to address gender inequality', 'Strengthen policies, programmes and actions that address root causes of gender inequality, in particular laws and policies to support equal access', 'suggested'],
    'renumbered (5.3 to default 1.2)' => ['Harness market mechanisms in policies', 'Strengthen public policies (markets)', 'Strengthen public policies to harness market mechanisms to enable sustainable agriculture and food systems', 'suggested'],
    'CFS code without a number' => ['Alternative to chemical pesticides', 'Promote alternatives to chemical pesticides', 'Promote, based on agroecological approaches, alternatives to chemical pesticides and greater integration of biodiversity', 'suggested'],
    'soil health is not 3.6' => ['Soil health & recycling', 'Recognize value of and strengthen support for AE approaches', 'Consistent with national contexts, recognize the value of and strengthen support for agroecological approaches that promote recycling, regeneration of soil health, optimizing and reducing reliance on external inputs', 'new'],
    'participatory research is not 4.3' => ['Participatory research, training & education', 'Responsible investment in participatory research and innovation', 'Promote and enable, responsible investment in participatory research and innovation on agroecological approaches', 'new'],
]);
