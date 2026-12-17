<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Shared by the default priority actions and the priority actions of an assessment.
 *
 * The code is `<recommendation>.<number>`, for example `4.5`. The recommendation and the number are not entered
 * separately: they are set from the code each time the row is saved, so they can never disagree with it. The number
 * exists so that lists sort in natural order (4.10 after 4.9) with the same query on every database.
 */
trait HasPriorityActionCode
{
    public static function bootHasPriorityActionCode(): void
    {
        static::saving(function (Model $model) {
            if (! preg_match('/^(\d{1,4})\.(\d{1,4})$/', (string) $model->code, $parts)) {
                throw new InvalidArgumentException("A priority action code must look like 1.2 (recommendation.number). Got '{$model->code}'.");
            }

            $model->recommendation_id = (int) $parts[1];
            $model->number = (int) $parts[2];
        });
    }

    /** @param Builder<static> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy($query->qualifyColumn('recommendation_id'))
            ->orderBy($query->qualifyColumn('number'));
    }
}
