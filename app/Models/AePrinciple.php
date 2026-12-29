<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AePrinciple extends Model
{
    use HasFactory;

    public function recommendations(): BelongsToMany
    {
        return $this->belongsToMany(Recommendation::class);
    }
}
