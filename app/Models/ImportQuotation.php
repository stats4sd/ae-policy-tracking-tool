<?php

namespace App\Models;

use App\Enums\ImportQuotationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A coded quotation of the source project. Uncoded quotations are counted in the report, not staged.
 *
 * @property ImportQuotationStatus $status
 * @property int $start_page
 * @property int $end_page
 * @property int|null $start_index
 * @property int|null $end_index
 * @property string $text
 * @property string|null $anchor_tier
 * @property int|null $anchor_start_offset
 * @property int|null $anchor_end_offset
 * @property array<int, string>|null $flags
 * @property int|null $extract_id
 */
class ImportQuotation extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'source_position' => 'array',
            'flags' => 'array',
            'status' => ImportQuotationStatus::class,
            'start_page' => 'integer',
            'end_page' => 'integer',
            'start_index' => 'integer',
            'end_index' => 'integer',
            'source_created_at' => 'datetime',
            'source_modified_at' => 'datetime',
        ];
    }

    public function spansPages(): bool
    {
        return $this->end_page > $this->start_page;
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /** @return BelongsTo<ImportDocument, $this> */
    public function importDocument(): BelongsTo
    {
        return $this->belongsTo(ImportDocument::class);
    }

    /** @return BelongsToMany<ImportCode, $this> */
    public function codes(): BelongsToMany
    {
        return $this->belongsToMany(ImportCode::class, 'import_code_quotation');
    }

    /** @return BelongsTo<Extract, $this> */
    public function extract(): BelongsTo
    {
        return $this->belongsTo(Extract::class);
    }
}
