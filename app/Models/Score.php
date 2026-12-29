<?php

namespace App\Models;

use App\Enums\ScoreGroup;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Score extends Model
{
    use HasFactory;

    protected $appends = ['label'];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'group' => ScoreGroup::class,
        ];
    }

    /** Shown wherever a score is picked or listed. Constraint has no numeric value, so it is shown by name only. */
    protected function label(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->score === null ? $this->name : "({$this->score}) {$this->name}",
        );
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
