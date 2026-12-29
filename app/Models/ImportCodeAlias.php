<?php

namespace App\Models;

use App\Enums\ImportCodeTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A confirmed mapping of a code name, reused in later imports.
 *
 * @property ImportCodeTarget $target_type
 * @property bool $links_to_default
 */
class ImportCodeAlias extends Model
{
    protected function casts(): array
    {
        return ['target_type' => ImportCodeTarget::class, 'links_to_default' => 'boolean'];
    }

    /** @return BelongsTo<DefaultPriorityAction, $this> */
    public function defaultPriorityAction(): BelongsTo
    {
        return $this->belongsTo(DefaultPriorityAction::class);
    }

    /** @return BelongsTo<Score, $this> */
    public function score(): BelongsTo
    {
        return $this->belongsTo(Score::class);
    }

    /** @return BelongsTo<Import, $this> */
    public function sourceImport(): BelongsTo
    {
        return $this->belongsTo(Import::class, 'source_import_id');
    }
}
