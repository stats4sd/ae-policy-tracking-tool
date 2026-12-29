<?php

namespace App\Models;

use App\Enums\OpeningType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A concrete next step for national policy, written by the assessment team and shown at the top of the summary.
 * Not to be confused with the five CFS recommendations (the Recommendation model).
 *
 * @property int $id
 * @property int $assessment_id
 * @property OpeningType $opening_type
 * @property string $title
 * @property string|null $description
 * @property int|null $priority_action_id
 * @property int|null $policy_document_id
 * @property int $sort_order
 */
class RecommendedAction extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'opening_type' => OpeningType::class,
        ];
    }

    /** @param Builder<static> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /** @return BelongsTo<PriorityAction, $this> */
    public function priorityAction(): BelongsTo
    {
        return $this->belongsTo(PriorityAction::class);
    }

    /** @return BelongsTo<PolicyDocument, $this> */
    public function policyDocument(): BelongsTo
    {
        return $this->belongsTo(PolicyDocument::class);
    }
}
