<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recommendation extends Model
{
    use HasFactory;

    public function aePrinciples(): BelongsToMany
    {
        return $this->belongsToMany(AePrinciple::class);
    }

    /**
     * The default priority actions. Priority actions belong to an assessment: to list those, use
     * `$assessment->priorityActions()` and filter by recommendation.
     *
     * @return HasMany<DefaultPriorityAction, $this>
     */
    public function defaultPriorityActions(): HasMany
    {
        return $this->hasMany(DefaultPriorityAction::class);
    }
}
