<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A document of the source project. A second document with the same content points at the first through duplicate_of_id.
 *
 * @property array<int, string>|null $group_names
 * @property int|null $document_type_id
 * @property bool $include
 */
class ImportDocument extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'group_names' => 'array',
            'include' => 'boolean',
            'page_count' => 'integer',
        ];
    }

    public function isSupported(): bool
    {
        return $this->unsupported_reason === null;
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /** @return HasMany<ImportDocumentPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(ImportDocumentPage::class);
    }

    /** @return HasMany<ImportQuotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(ImportQuotation::class);
    }

    /** @return BelongsTo<ImportDocument, $this> */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(ImportDocument::class, 'duplicate_of_id');
    }

    /** @return BelongsTo<DocumentType, $this> */
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    /** @return BelongsTo<PolicyDocument, $this> */
    public function policyDocument(): BelongsTo
    {
        return $this->belongsTo(PolicyDocument::class);
    }
}
