<?php

namespace App\Models;

use App\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One run of the source importer for one assessment: from the uploaded project file to a finished or rolled back import.
 *
 * @property ImportStatus $status
 * @property array<string, mixed>|null $report
 * @property array<string, mixed>|null $priority_action_snapshot The assessment's priority actions and keywords as they were when the mapping was confirmed.
 * @property array<int, int>|null $kept_priority_action_ids
 * @property Carbon|null $mapping_confirmed_at
 */
class Import extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'report' => 'array',
            'priority_action_snapshot' => 'array',
            'kept_priority_action_ids' => 'array',
            'parse_started_at' => 'datetime',
            'parsed_at' => 'datetime',
            'mapping_confirmed_at' => 'datetime',
            'build_started_at' => 'datetime',
            'built_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
            'rolled_back_at' => 'datetime',
        ];
    }

    /** Imports that still block a new import for the same assessment. @param Builder<static> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), ImportStatus::activeValues());
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ImportDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ImportDocument::class);
    }

    /** @return HasMany<ImportCode, $this> */
    public function codes(): HasMany
    {
        return $this->hasMany(ImportCode::class);
    }

    /**
     * Every priority action of the import's assessment (the key on both sides is the assessment id).
     *
     * @return HasMany<PriorityAction, $this>
     */
    public function assessmentPriorityActions(): HasMany
    {
        return $this->hasMany(PriorityAction::class, 'assessment_id', 'assessment_id');
    }

    /** Whether the mapping can still be changed: the import waits for it and nobody has confirmed it. */
    public function isMappingEditable(): bool
    {
        return $this->status === ImportStatus::AwaitingMapping && ! $this->isMappingConfirmed();
    }

    /** Whether a person has confirmed the code and document mapping (spec 6.3). */
    public function isMappingConfirmed(): bool
    {
        return $this->mapping_confirmed_at !== null;
    }

    /** @return HasMany<ImportQuotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(ImportQuotation::class);
    }
}
