<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A confirmed pairing of a document group name with a document type, reused in later imports. */
class ImportDocumentGroupAlias extends Model
{
    /** @return BelongsTo<DocumentType, $this> */
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    /** @return BelongsTo<Import, $this> */
    public function sourceImport(): BelongsTo
    {
        return $this->belongsTo(Import::class, 'source_import_id');
    }
}
