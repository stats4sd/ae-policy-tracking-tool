<?php

namespace App\Models;

use App\Enums\ScoreGroup;
use App\Support\Dashboard\ScoreProfile;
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
     * Where the score sits on the scale of -4 to 5. Null for a constraint, which is not on the scale.
     * Reads the group of the score, not the sign of its value.
     */
    public function scalePlace(): ?int
    {
        return match ($this->group) {
            ScoreGroup::GoingBeyond => ScoreProfile::EXEMPLARY,
            ScoreGroup::Alignment => max(1, min(4, (int) $this->score)),
            ScoreGroup::PerverseIncentive => -max(1, min(4, abs((int) $this->score))),
            ScoreGroup::Constraint, null => null,
        };
    }

    public function isConstraint(): bool
    {
        return $this->group === ScoreGroup::Constraint;
    }

    /**
     * Name of each score by its place on the scale, most regressive first: [-4 => 'Operationalized regressive', ...].
     * Places without a score in the database are left out.
     *
     * @return array<int, string>
     */
    public static function scaleNames(): array
    {
        return static::all()
            ->filter(fn (self $score) => $score->scalePlace() !== null)
            ->sortBy(fn (self $score) => $score->scalePlace())
            ->mapWithKeys(fn (self $score) => [$score->scalePlace() => $score->name])
            ->all();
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
