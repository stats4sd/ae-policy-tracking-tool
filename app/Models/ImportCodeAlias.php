<?php

namespace App\Models;

use App\Enums\ImportCodeTarget;
use Illuminate\Database\Eloquent\Model;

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
}
