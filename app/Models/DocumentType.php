<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentType extends Model
{
    use HasFactory;

    /** @return HasMany<PolicyDocument, $this> */
    public function policyDocuments(): HasMany
    {
        return $this->hasMany(PolicyDocument::class);
    }
}
