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
        // An extract that ends on its own first page is a single-page extract: end_page_number stays null (spec 5.6).
        static::saving(function (self $extract) {
            if ($extract->end_page_number !== null && $extract->end_page_number === $extract->page_number) {
                $extract->end_page_number = null;
            }
        });

        static::addGlobalScope(function (Builder $query) {
            $query
                ->orderBy('extracts.policy_document_id', 'asc')
                ->orderBy('extracts.page_number', 'asc')
                ->orderBy('extracts.start_offset', 'asc');
        });
    }

    /**
     * Extracts that count as evidence: verified, or added by a person. The two conditions are grouped, so the scope
     * is safe to combine with other conditions.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVerified(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('extracts.verified', true)
            ->orWhere('extracts.automatic', false));
    }

    /**
     * Extracts that cover page N: they start on it, end on it, or run across it.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOverlappingPage(Builder $query, int $page): void
    {
        $query->where('extracts.page_number', '<=', $page)
            ->whereRaw('COALESCE(extracts.end_page_number, extracts.page_number) >= ?', [$page]);
    }

    /**
     * The page the extract ends on. Extracts that do not cross a page have no `end_page_number`.
     * Old extracts from before pages existed have no page at all: then there is no end page either.
     */
    protected function endPage(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => $this->end_page_number ?? $this->page_number,
        );
    }

    /**
     * The page or page range, for display and exports: "9" or "9–10". Empty for an old extract without a page.
     */
    protected function pageRange(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->page_number !== null && $this->end_page > $this->page_number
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

    /** The staged quotation this extract was built from, when it was imported. @return BelongsTo<ImportQuotation, $this> */
    public function importQuotation(): BelongsTo
    {
        return $this->belongsTo(ImportQuotation::class);
    }

    /** @return BelongsTo<PolicyDocument, $this> */
    public function policyDocument(): BelongsTo
    {
        return $this->belongsTo(PolicyDocument::class);
    }

    /**
     * The priority actions this extract is about. Each link carries its own score (`pivot.score_id`).
     *
     * @return BelongsToMany<PriorityAction, $this>
     */
    public function priorityActions(): BelongsToMany
    {
        return $this->belongsToMany(PriorityAction::class)
            ->using(ExtractPriorityAction::class)
            ->withPivot('id', 'score_id');
    }

    /**
     * Score for each priority action: [priority action id => score id or null].
     *
     * @return array<int, int|null>
     */
    public function priorityActionScores(): array
    {
        return $this->priorityActions
            ->mapWithKeys(fn (PriorityAction $action) => [$action->id => $action->pivot->score_id])
            ->all();
    }

    /**
     * Replace the priority actions of this extract, each with its own score.
     *
     * @param  array<int, array{priority_action_id: int, score_id?: int|null}>  $links
     */
    public function syncPriorityActions(array $links): void
    {
        $this->priorityActions()->sync(
            collect($links)->mapWithKeys(fn (array $link) => [
                $link['priority_action_id'] => ['score_id' => $link['score_id'] ?? null],
            ])->all()
        );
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
            get: fn (): string => $this->verified ? 'yellow' : 'lightblue',
        );
    }
}
