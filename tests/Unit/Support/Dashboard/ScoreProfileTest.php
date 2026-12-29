<?php

use App\Enums\ScoreGroup;
use App\Support\Dashboard\ScoreProfile;

/** Builds a profile from a plain list of quotation scores. */
function profileOf(int ...$scores): ScoreProfile
{
    return new ScoreProfile(array_count_values($scores));
}

it('gives the score of the worked examples in the scoring document', function (array $scores, int $expected) {
    expect(profileOf(...$scores)->score())->toBe($expected);
})->with([
    'alignment only' => [[1, 2, 2, 3], 3],
    'regressive reduces the score' => [[2, 3, -1, -2], 1],
    'exemplary adds one, once' => [[3, 4, 5, 5], 5],
    'exemplary and regressive' => [[4, 5, -4], 1],
    'regressive only' => [[-1, -3], -3],
    'exemplary only' => [[5], 1],
    'nothing scored' => [[], 0],
]);

it('leaves constraints and unscored quotations out of the score', function () {
    $profile = new ScoreProfile([2 => 1], constraints: 5, unscored: 3);

    expect($profile->score())->toBe(2)
        ->and($profile->scored())->toBe(1)
        ->and($profile->total())->toBe(9);
});

it('has evidence but scores 0 when there are only constraints', function () {
    $profile = new ScoreProfile(constraints: 2);

    expect($profile->hasEvidence())->toBeTrue()
        ->and($profile->score())->toBe(0);
});

it('counts a score by its group, not by the sign of its value', function (?ScoreGroup $group, ?int $value, int|string $bucket) {
    expect(ScoreProfile::bucket($group, $value))->toBe($bucket);
})->with([
    [ScoreGroup::Alignment, 3, 3],
    [ScoreGroup::GoingBeyond, 5, 5],
    [ScoreGroup::PerverseIncentive, -2, -2],
    [ScoreGroup::PerverseIncentive, 2, -2],
    [ScoreGroup::Constraint, null, 'constraint'],
    [null, null, 'unscored'],
]);

it('says what the score would be without the regressive quotations', function () {
    expect(profileOf(4, 5, -4)->scoreWithoutRegressive())->toBe(5);
});

it('splits supportive quotations into commitments and delivery', function () {
    $profile = profileOf(1, 2, 2, 3, 4, 5, -1);

    expect($profile->commitments())->toBe(3)
        ->and($profile->delivery())->toBe(3)
        ->and($profile->commitmentShare())->toBe(50)
        ->and(profileOf(-1)->commitmentShare())->toBeNull();
});

it('merges profiles by adding their counts', function () {
    $merged = ScoreProfile::merge(
        new ScoreProfile([2 => 1, -1 => 1], constraints: 1),
        new ScoreProfile([2 => 2, 5 => 1], unscored: 4),
    );

    expect($merged->counts[2])->toBe(3)
        ->and($merged->counts[-1])->toBe(1)
        ->and($merged->constraints)->toBe(1)
        ->and($merged->unscored)->toBe(4)
        ->and($merged->score())->toBe(2);
});
