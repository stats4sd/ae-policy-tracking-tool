<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * An extract linked to a priority action. The score belongs to this pair: one extract can carry
 * a different score for each of its priority actions.
 */
class ExtractPriorityAction extends Pivot
{
    protected $table = 'extract_priority_action';

    public $incrementing = true;

    /** @return BelongsTo<Score, $this> */
    public function score(): BelongsTo
    {
        return $this->belongsTo(Score::class);
    }
}
