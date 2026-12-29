<?php

use App\Enums\OpeningType;
use App\Enums\ScoreGroup;
use App\Models\Score;

it('places a score on the scale by its group, not by the sign of its value', function (?ScoreGroup $group, ?int $value, ?int $place) {
    expect(Score::factory()->make(['group' => $group, 'score' => $value])->scalePlace())->toBe($place);
})->with([
    'alignment' => [ScoreGroup::Alignment, 3, 3],
    'going beyond' => [ScoreGroup::GoingBeyond, 5, 5],
    'perverse incentive' => [ScoreGroup::PerverseIncentive, -2, -2],
    'perverse incentive stored as positive' => [ScoreGroup::PerverseIncentive, 2, -2],
    'constraint is not on the scale' => [ScoreGroup::Constraint, null, null],
    'no group is not on the scale' => [null, 2, null],
]);

it('names the places of the scale, most regressive first, without the constraint', function () {
    Score::factory()->create(['name' => 'Exemplary', 'score' => 5, 'group' => ScoreGroup::GoingBeyond]);
    Score::factory()->create(['name' => 'Nominal', 'score' => 1, 'group' => ScoreGroup::Alignment]);
    Score::factory()->create(['name' => 'Entrenched', 'score' => -4, 'group' => ScoreGroup::PerverseIncentive]);
    Score::factory()->create(['name' => 'Constraint', 'score' => null, 'group' => ScoreGroup::Constraint]);

    expect(Score::scaleNames())->toBe([-4 => 'Entrenched', 1 => 'Nominal', 5 => 'Exemplary']);
});

it('is evidence for the kinds of opening that list quotations', function (ScoreGroup $group, ?int $value, ?OpeningType $expected) {
    $score = Score::factory()->make(['group' => $group, 'score' => $value]);

    $kinds = array_values(array_filter(OpeningType::cases(), fn (OpeningType $type) => $type->isEvidencedBy($score)));

    expect($kinds)->toBe($expected === null ? [] : [$expected]);
})->with([
    'regressive' => [ScoreGroup::PerverseIncentive, -3, OpeningType::PerverseIncentive],
    'nominal' => [ScoreGroup::Alignment, 1, OpeningType::Commitment],
    'programmatic' => [ScoreGroup::Alignment, 2, OpeningType::Commitment],
    'in law' => [ScoreGroup::Alignment, 3, OpeningType::Exemplary],
    'exemplary' => [ScoreGroup::GoingBeyond, 5, OpeningType::Exemplary],
    'constraint' => [ScoreGroup::Constraint, null, OpeningType::Constraint],
]);
