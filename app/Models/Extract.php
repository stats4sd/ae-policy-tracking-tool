<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Znck\Eloquent\Relations\BelongsToThrough;

class Extract extends Model
{
    use HasFactory, SoftDeletes;
    use \Znck\Eloquent\Traits\BelongsToThrough;

    protected function casts(): array
    {
        return [
            'verified' => 'boolean',
            'automatic' => 'boolean',
        ];
    }

    protected static function booted()
    {
        // Always order extracts by start_offset within a policy document
        static::addGlobalScope(function (Builder $query) {
            $query
                ->orderBy('extracts.policy_document_id', 'asc')
                ->orderBy('extracts.page_number', 'asc')
                ->orderBy('extracts.start_offset', 'asc');
        });
    }

    /**
     * The page the extract ends on. Extracts that do not cross a page have no `end_page_number`.
     */
    protected function endPage(): Attribute
    {
        return Attribute::make(
            get: fn (): int => $this->end_page_number ?? $this->page_number,
        );
    }

    /**
     * The page or page range, for display and exports: "9" or "9–10".
     */
    protected function pageRange(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->end_page > $this->page_number
                ? $this->page_number.'–'.$this->end_page
                : (string) $this->page_number,
        );
    }

    /** @return BelongsToThrough<Assessment, $this> */
    public function assessment(): BelongsToThrough
    {
        return $this->belongsToThrough(Assessment::class, [PolicyDocument::class]);
    }

    /**
     * Whether the user may see or change this extract: a member of its assessment, or an admin.
     */
    public function isAccessibleBy(?User $user): bool
    {
        return (bool) $this->policyDocument?->isAccessibleBy($user);
    }

    /** @return BelongsTo<PolicyDocument, $this> */
    public function policyDocument(): BelongsTo
    {
        return $this->belongsTo(PolicyDocument::class);
    }

    /** @return BelongsToMany<PriorityAction, $this> */
    public function priorityActions(): BelongsToMany
    {
        return $this->belongsToMany(PriorityAction::class);
    }

    /** @return BelongsToMany<SearchTerm, $this> */
    public function searchTerms(): BelongsToMany
    {
        return $this->belongsToMany(SearchTerm::class);
    }

    /** @return BelongsToMany<Statement, $this> */
    public function statements(): BelongsToMany
    {
        return $this->belongsToMany(Statement::class);
    }

    /** @return BelongsTo<Score, $this> */
    public function score(): BelongsTo
    {
        return $this->belongsTo(Score::class);
    }

    /** @return BelongsTo<Theme, $this> */
    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class);
    }

    public function formattedExtract(): Attribute
    {
        return new Attribute(
            get: function () {
                $extract = $this->extract;

                // Replace newlines with spaces
                $extract = str_replace("\n", ' ', $extract);
                $extract = str_replace("\r", ' ', $extract);

                // Replace multiple spaces with a single space
                $extract = preg_replace('/\s+/', ' ', $extract);

                return trim($extract);
            },
        );
    }

    public function verifiedColour(): Attribute
    {
        return new Attribute(
            get: fn(): string => $this->verified ? 'yellow' : 'lightblue',
        );
    }

}
