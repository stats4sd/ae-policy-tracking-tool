<?php

namespace App\Models;

use App\Enums\ScoreGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Score extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'group' => ScoreGroup::class,
        ];
    }

    /**
     * The extract and priority action links that carry this score.
     *
     * @return HasMany<ExtractPriorityAction, $this>
     */
    public function extractPriorityActions(): HasMany
    {
        return $this->hasMany(ExtractPriorityAction::class);
    }
}
