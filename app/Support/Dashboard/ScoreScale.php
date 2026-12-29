<?php

namespace App\Support\Dashboard;

use App\Models\Score;

/**
 * The names of the scores on the scale, for chart legends.
 */
class ScoreScale
{
    /**
     * Name of each score by its place on the scale, most regressive first: [-4 => 'Operationalized regressive', ...].
     * Places without a score in the database are left out.
     *
     * @return array<int, string>
     */
    public static function names(): array
    {
        $names = Score::all()
            ->mapWithKeys(fn (Score $score) => [ScoreProfile::bucket($score->group, $score->score) => $score->name]);

        return collect(ScoreProfile::SCALE)
            ->filter(fn (int $place) => $names->has($place))
            ->mapWithKeys(fn (int $place) => [$place => $names[$place]])
            ->all();
    }
}
