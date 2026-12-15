<?php

use App\Imports\CodeClassifier;

it('classifies code names by the teams naming habit', function (string $name, string $kind) {
    expect((new CodeClassifier)->classify($name))->toBe($kind);
})->with([
    ['1.1_Integrate AE and RA in policies & plans', 'priority_action'],
    ['5.3_Harness market mechanisms in policies', 'priority_action'],
    ['CFS_Alternative to chemical pesticides', 'priority_action'],
    ['CFS_Investment in SMEs', 'priority_action'],
    ['APIIS 1_Nominal', 'score'],
    ['APIIS -1_Nominally Regressive', 'score'],
    ['APIIS 4.2_Operationalized-Authority/Implemented', 'score'],
    ['APIIS 5_Exemplary', 'score'],
    ['Constraint', 'constraint'],
    ['  constraint ', 'constraint'],
    ['Some other code', 'unknown'],
    ['', 'unknown'],
    ['APIIS without a number', 'unknown'],
    ['1_no dot', 'unknown'],
]);
