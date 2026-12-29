<?php

namespace App\Models;

use App\Models\Concerns\HasPriorityActionCode;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A priority action of one assessment. Every assessment has its own list, copied from the default list when the
 * assessment is created. Never query this model without an assessment: use `$assessment->priorityActions()`.
 *
 * @property int $id
 * @property int $assessment_id
 * @property int $recommendation_id
 * @property int|null $default_priority_action_id
 * @property int|null $import_id
 * @property string $code
 * @property int $number
 * @property string $name
 * @property string $short_name
 * @property-read string $display_name
 */
class PriorityAction extends Model
{
    use HasFactory;
    use HasPriorityActionCode;

    protected static function booted(): void
    {
        // The database cascades when an assessment is deleted for good. This guard is for deleting a single priority action.
        static::deleting(function (self $priorityAction) {
            if ($priorityAction->isInUse()) {
                throw new DomainException("Priority action {$priorityAction->code} still has extracts, statements or themes. Move or remove them first.");
            }
        });
    }

    /** The short name, or the full name when there is no short name. */
    protected function displayName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->short_name ?: $this->name,
        );
    }

    /** Extracts, statements or themes are linked to this priority action. */
    public function isInUse(): bool
    {
        return $this->extracts()->exists()
            || $this->statements()->withoutGlobalScopes()->exists()
            || $this->themes()->exists();
    }

    /** @param Builder<static> $query */
    public function scopeForAssessment(Builder $query, Assessment|int $assessment): void
    {
        $query->where($query->qualifyColumn('assessment_id'), $assessment instanceof Assessment ? $assessment->getKey() : $assessment);
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /** @return BelongsTo<DefaultPriorityAction, $this> */
    public function defaultPriorityAction(): BelongsTo
    {
        return $this->belongsTo(DefaultPriorityAction::class);
    }

    /**
     * The import that created this priority action, if one did.
     *
     * @return BelongsTo<Import, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(Recommendation::class);
    }

    public function statements(): HasMany
    {
        return $this->hasMany(Statement::class);
    }

    public function extracts(): BelongsToMany
    {
        return $this->belongsToMany(Extract::class)
            ->using(ExtractPriorityAction::class)
            ->withPivot('id', 'score_id');
    }

    /** @return HasMany<SearchTerm, $this> */
    public function searchTerms(): HasMany
    {
        return $this->hasMany(SearchTerm::class);
    }

    /** @return HasMany<Theme, $this> */
    public function themes(): HasMany
    {
        return $this->hasMany(Theme::class);
    }
}
