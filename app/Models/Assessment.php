<?php

namespace App\Models;

use App\Enums\AssessmentStatus;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stats4sd\FilamentTeamManagement\Models\Team;

// # Assessments are used as the tenant: users can join specific assessments, and the entire front-end is scoped to a specific assessment. Admin users should be able to access all assessments; other users may have access to one or multiple based on specific assignments.
class Assessment extends Team implements HasName
{
    use HasFactory;
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function ($query) {
            // set default status to 'In Progress' on creation
            $query->status = AssessmentStatus::InProgress;
        });

        static::created(function (self $assessment) {
            $assessment->copyDefaultPriorityActions();
        });
    }

    /**
     * Give the assessment its own copy of the default priority actions, and of their default search terms.
     * Changing the defaults later does not change this copy. All or nothing.
     */
    public function copyDefaultPriorityActions(): void
    {
        DB::transaction(function () {
            DefaultPriorityAction::with('defaultSearchTerms')->ordered()->get()->each(function (DefaultPriorityAction $default) {
                $priorityAction = $this->priorityActions()->create([
                    'default_priority_action_id' => $default->id,
                    'code' => $default->code,
                    'name' => $default->name,
                    'short_name' => $default->short_name,
                ]);

                foreach ($default->defaultSearchTerms as $term) {
                    $this->searchTerms()->create([
                        'priority_action_id' => $priorityAction->id,
                        'phrase' => $term->getTranslations('phrase'),
                    ]);
                }
            });
        });
    }

    /** @return HasMany<PriorityAction, $this> */
    public function priorityActions(): HasMany
    {
        return $this->hasMany(PriorityAction::class);
    }

    /**
     * Generate an invitation to join this team for each of the provided email addresses
     */
    public function sendInvites(array $emails): void
    {

        foreach ($emails as $email) {
            // if email is empty, skip to next email
            if ($email == null || $email == '') {
                continue;
            }

            $this->invites()->create([
                'email' => $email,
                'inviter_id' => auth()->id(),
                'token' => Str::random(24),
            ]);
        }
    }

    /** @return BelongsTo<Jurisdiction, $this> */
    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function statements(): HasMany
    {
        return $this->hasMany(Statement::class);
    }

    public function policyDocuments(): HasMany
    {
        return $this->hasMany(PolicyDocument::class);
    }

    /**
     * The next steps for national policy that the team wrote for the summary, in display order.
     *
     * @return HasMany<RecommendedAction, $this>
     */
    public function recommendedActions(): HasMany
    {
        return $this->hasMany(RecommendedAction::class)->ordered();
    }

    /** @return HasMany<Import, $this> */
    public function imports(): HasMany
    {
        return $this->hasMany(Import::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('is_admin');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'assessment_user', 'assessment_id', 'user_id')->withPivot('is_admin');
    }

    /**
     * Members flagged as assessment admins (`assessment_user.is_admin`).
     *
     * @return BelongsToMany<User, $this>
     */
    public function admins(): BelongsToMany
    {
        return $this->members()->wherePivot('is_admin', true);
    }

    public function getFilamentName(): string
    {
        return $this->title ?? $this->jurisdiction?->name ?? '';
    }

    // Override Team model's invites relationship to use our Invite model, to enable email sending on invite creation

    /** @return HasMany<Invite, $this> */
    public function invites(): HasMany
    {
        return $this->hasMany(Invite::class, 'assessment_id', 'id');
    }

    /** @return HasMany<SearchTerm, $this> */
    public function searchTerms(): HasMany
    {
        return $this->hasMany(SearchTerm::class);
    }

    /** @return HasManyThrough<Extract, PolicyDocument, $this> */
    public function extracts(): HasManyThrough
    {
        return $this->hasManyThrough(Extract::class, PolicyDocument::class);
    }

    /** @return HasManyThrough<Extract, PolicyDocument, $this> */
    public function verifiedExtracts(): HasManyThrough
    {
        return $this->hasManyThrough(Extract::class, PolicyDocument::class)
            ->where(fn ($q) => $q->where('extracts.verified', true)->orWhere('extracts.automatic', false));
    }

    /** @return BelongsTo<Language, $this> */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }
}
