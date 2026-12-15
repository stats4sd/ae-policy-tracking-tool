<?php

namespace App\Models;

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A code of the source project and what it is mapped to on the platform.
 *
 * @property ImportCodeTarget $target_type
 * @property ImportMatchStatus $match_status
 * @property array<int, string>|null $group_names
 * @property int $quotation_count
 * @property string|null $proposed_code
 * @property string|null $proposed_short_name
 * @property string|null $proposed_name
 * @property int|null $default_priority_action_id
 * @property int|null $merge_into_import_code_id
 * @property int|null $priority_action_id
 * @property int|null $score_id
 * @property string|null $match_reason
 * @property Carbon|null $confirmed_at
 * @property int|null $confirmed_by_id
 */
class ImportCode extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'group_names' => 'array',
            'target_type' => ImportCodeTarget::class,
            'match_status' => ImportMatchStatus::class,
            'quotation_count' => 'integer',
            'confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /** @return BelongsToMany<ImportQuotation, $this> */
    public function quotations(): BelongsToMany
    {
        return $this->belongsToMany(ImportQuotation::class, 'import_code_quotation');
    }

    /** @return BelongsTo<DefaultPriorityAction, $this> */
    public function defaultPriorityAction(): BelongsTo
    {
        return $this->belongsTo(DefaultPriorityAction::class);
    }

    /** @return BelongsTo<ImportCode, $this> */
    public function mergeInto(): BelongsTo
    {
        return $this->belongsTo(ImportCode::class, 'merge_into_import_code_id');
    }

    /** @return BelongsTo<PriorityAction, $this> */
    public function priorityAction(): BelongsTo
    {
        return $this->belongsTo(PriorityAction::class);
    }

    /** @return BelongsTo<Score, $this> */
    public function score(): BelongsTo
    {
        return $this->belongsTo(Score::class);
    }

    /** @return BelongsTo<User, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_id');
    }
}
