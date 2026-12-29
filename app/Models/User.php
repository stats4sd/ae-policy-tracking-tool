<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends \Stats4sd\FilamentTeamManagement\Models\User
{
    use HasApiTokens, HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (User $user) {
            if (empty($user->password)) {
                $user->password = Str::random(32);
            }
        });
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    /**
     * Whether the user can administer the assessment: import into it and edit its priority actions.
     * Platform admins always can. Otherwise the user must be flagged as an admin of that assessment.
     */
    public function isAssessmentAdmin(Assessment $assessment): bool
    {
        return $this->isAdmin() || $assessment->admins()->whereKey($this->getKey())->exists();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'admin') {
            return $this->isAdmin();
        }

        return true;
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $this->isAdmin() || $this->assessments->contains($tenant->id);
    }

    public function getTenants(Panel $panel): Collection
    {
        if ($this->isAdmin()) {
            return Assessment::all();
        }

        return $this->assessments;
    }

    /** @return BelongsToMany<Assessment, $this> */
    public function assessments(): BelongsToMany
    {
        return $this->belongsToMany(Assessment::class, 'assessment_user');
    }
}
