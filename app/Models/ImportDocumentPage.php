<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The source's text for one page. Kept so anchoring can be repeated without the original project file. */
class ImportDocumentPage extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<ImportDocument, $this> */
    public function importDocument(): BelongsTo
    {
        return $this->belongsTo(ImportDocument::class);
    }
}
