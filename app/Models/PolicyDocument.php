<?php

namespace App\Models;

use App\Enums\TextDirection;
use App\Events\PolicyDocumentProcessingStarted;
use App\Events\PolicyDocumentProcessingStopped;
use App\Jobs\PolicyDocumentAutoSearch;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class PolicyDocument extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    protected $table = 'policy_documents';

    protected $casts = [
        'text_direction' => TextDirection::class,
        'processing' => 'boolean',
    ];

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /** @return BelongsToMany<Statement, $this> */
    public function statements(): BelongsToMany
    {
        return $this->belongsToMany(Statement::class);
    }

    /** The import that created this document, if any. @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /** @return BelongsTo<DocumentType, $this> */
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    /** @return HasMany<PolicyDocumentPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(PolicyDocumentPage::class);
    }

    /** @return HasMany<Extract, $this> */
    public function extracts(): HasMany
    {
        return $this->hasMany(Extract::class);
    }

    /** @return HasMany<Extract, $this> */
    public function automaticExtracts(): HasMany
    {
        return $this->hasMany(Extract::class)
            ->where('automatic', true)
            ->where('verified', false);
    }

    /** @return HasMany<Extract, $this> */
    public function verifiedExtracts(): HasMany
    {
        // The two conditions must be grouped. Without the closure the generated SQL is
        // `policy_document_id = ? and verified = ? or automatic = ?`, which counts every
        // manual extract in the database against every document.
        return $this->hasMany(Extract::class)
            ->where(fn ($query) => $query->where('extracts.verified', true)->orWhere('extracts.automatic', false));
    }

    /**
     * Whether the user may see or change this document: a member of its assessment, or an admin.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $assessment = $this->assessment;

        return $assessment ? $user->canAccessTenant($assessment) : $user->isAdmin();
    }

    public function processing(): void
    {
        $this->update(['processing' => true]);
        PolicyDocumentProcessingStarted::dispatch($this);
    }

    public function stopProcessing(): void
    {
        $this->update(['processing' => false]);
        PolicyDocumentProcessingStopped::dispatch($this);
    }

    public function deleteAutomaticExtracts(): void
    {
        $this->extracts()->where('automatic', true)->where('verified', false)->forceDelete();
    }

    public function runAutomaticSearch(): void
    {
        $this->deleteAutomaticExtracts();
        $this->processing();
        PolicyDocumentAutoSearch::dispatch($this);
    }

    /** @return Attribute<string, $this> */
    public function yearString(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->year.($this->end_year ? ' - '.$this->end_year : ''),
        );
    }

    /**
     * The language to read search terms in: the document's own language, else the assessment's, else English.
     * Lower case, because translations are stored under lower case keys ("en", "fr"). Old documents have no language.
     */
    public function searchLanguage(): string
    {
        return strtolower($this->language_id ?: $this->assessment?->language_id ?: 'en');
    }

    /**
     * The text of a search term for this document: in the document's language, else the assessment's, else English.
     * Empty when the term has no translation in any of them.
     */
    public function searchTermText(SearchTerm $term): string
    {
        foreach (array_unique([$this->searchLanguage(), strtolower((string) $this->assessment?->language_id), 'en']) as $language) {
            if ($language === '') {
                continue;
            }

            $text = $term->getTranslation('phrase', $language, useFallbackLocale: false);

            if (filled($text)) {
                return $text;
            }
        }

        return '';
    }

    // by default, the policy document is in the default language of the assessment, but this can be overridden, for example if most documents are in French and only a few in English.
    /** @return BelongsTo<Language, $this> */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }
}
