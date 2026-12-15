<?php

namespace App\Models;

use App\Models\Concerns\HasPriorityActionCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The default list of priority actions, managed by platform admins. Each new assessment gets a copy of it
 * (see Assessment::copyDefaultPriorityActions). Changing the default list does not change existing assessments.
 *
 * @property int $id
 * @property int $recommendation_id
 * @property string $code
 * @property int $number
 * @property string $name
 * @property string $short_name
 */
class DefaultPriorityAction extends Model
{
    use HasFactory;
    use HasPriorityActionCode;

    /** @return BelongsTo<Recommendation, $this> */
    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(Recommendation::class);
    }

    /** @return HasMany<DefaultSearchTerm, $this> */
    public function defaultSearchTerms(): HasMany
    {
        return $this->hasMany(DefaultSearchTerm::class);
    }

    /** @return HasMany<PriorityAction, $this> */
    public function priorityActions(): HasMany
    {
        return $this->hasMany(PriorityAction::class);
    }
}
