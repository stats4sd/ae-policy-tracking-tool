<?php

namespace App\Imports\Build;

use App\Enums\ImportQuotationStatus;
use App\Imports\Anchoring\AnchorTier;
use App\Imports\Anchoring\QuotationAnchorer;
use App\Imports\Anchoring\StagedQuotationSegmenter;
use App\Models\Extract;
use App\Models\ImportDocument;
use App\Models\ImportQuotation;
use App\Models\PolicyDocument;
use Illuminate\Support\Facades\DB;

/**
 * Turns the staged quotations of one document into extracts (spec 6.4, steps 3 and 4): anchors each one on the
 * platform's page content, pairs its priority actions with its score, and creates the extract unless a person has to
 * decide something first. Safe to run again: a quotation that has an extract is left as it is.
 */
class QuotationExtractBuilder
{
    /** Flag for a quotation on a document whose page count differs from the source's and whose anchor is weak. */
    public const PAGE_COUNT_MISMATCH = 'page_count_mismatch';

    public function __construct(
        private readonly QuotationAnchorer $anchorer,
        private readonly StagedQuotationSegmenter $segmenter,
    ) {}

    /** @return array{built: int, needs_review: int, skipped: int} */
    public function buildAll(ImportDocument $document, PolicyDocument $policyDocument): array
    {
        $platformPages = $policyDocument->pages()->pluck('content', 'page_number')->map(fn ($c): string => (string) $c)->all();
        $sourcePages = $document->pages()->whereNotNull('source_text')->pluck('source_text', 'page_number')->all();
        $mismatch = $platformPages === [] || ($document->page_count > 0 && count($platformPages) !== $document->page_count);
        $key = 'doc'.$document->id;

        $counts = ['built' => 0, 'needs_review' => 0, 'skipped' => 0];

        $document->quotations()->where('status', ImportQuotationStatus::Pending->value)->with('codes')->orderBy('id')
            ->chunkById(200, function ($quotations) use ($policyDocument, $platformPages, $sourcePages, $mismatch, $key, &$counts): void {
                foreach ($quotations as $quotation) {
                    $status = $this->build($quotation, $policyDocument, $platformPages, $sourcePages, $mismatch, $key);
                    $counts[match ($status) {
                        ImportQuotationStatus::Built => 'built',
                        ImportQuotationStatus::Skipped => 'skipped',
                        default => 'needs_review',
                    }]++;
                }
            });

        $this->anchorer->forget($key);

        return $counts;
    }

    /**
     * @param  array<int, string>  $platformPages
     * @param  array<int, string>  $sourcePages
     */
    private function build(ImportQuotation $quotation, PolicyDocument $policyDocument, array $platformPages, array $sourcePages, bool $mismatch, string $key): ImportQuotationStatus
    {
        if (trim($quotation->text) === '') {
            return $this->finish($quotation, ImportQuotationStatus::Skipped, [], ['empty_text']);
        }

        $pairing = QuotationPairing::for($quotation);
        if ($pairing->skipReason !== null) {
            return $this->finish($quotation, ImportQuotationStatus::Skipped, [], [$pairing->skipReason]);
        }

        $result = $this->anchorer->anchor($this->segmenter->segments($quotation, $sourcePages), $platformPages, $key);
        $flags = $result->flags();
        if ($mismatch && in_array($result->tier, [AnchorTier::Approximate, AnchorTier::PageOnly], true)) {
            $flags[] = self::PAGE_COUNT_MISMATCH;
        }
        $anchor = [
            'anchor_tier' => $result->tier->value,
            'anchor_start_offset' => $result->startOffset,
            'anchor_end_offset' => $result->endOffset,
        ];

        if ($pairing->blocking !== []) {
            return $this->finish($quotation, ImportQuotationStatus::NeedsReview, $anchor, array_merge($pairing->blocking, $flags));
        }

        $extract = $this->createExtract($quotation, $policyDocument, $anchor, $pairing->priorityActionIds, $pairing->scoreId);

        return $this->finish($quotation, $flags === [] ? ImportQuotationStatus::Built : ImportQuotationStatus::NeedsReview, $anchor + ['extract_id' => $extract->id], $flags);
    }

    /**
     * Creates the extract of a quotation, or returns the one it already has. Used by the build, and by the review
     * queue when a person has resolved a blocking flag.
     *
     * @param  array{anchor_start_offset: int, anchor_end_offset: int}|array<string, mixed>  $anchor
     * @param  list<int>  $priorityActionIds  each one gets the score
     */
    public function createExtract(ImportQuotation $quotation, PolicyDocument $policyDocument, array $anchor, array $priorityActionIds, ?int $scoreId): Extract
    {
        return $this->createExtractWithScores($quotation, $policyDocument, $anchor, array_fill_keys($priorityActionIds, $scoreId));
    }

    /**
     * Like createExtract, with a score of its own for each priority action.
     *
     * @param  array<string, mixed>  $anchor
     * @param  array<int, int|null>  $scores  score id (or null) by priority action id
     */
    public function createExtractWithScores(ImportQuotation $quotation, PolicyDocument $policyDocument, array $anchor, array $scores): Extract
    {
        return DB::transaction(function () use ($quotation, $policyDocument, $anchor, $scores): Extract {
            $existing = Extract::withTrashed()->where('import_quotation_id', $quotation->id)->first();
            if ($existing !== null) {
                return $existing;
            }

            $extract = Extract::create([
                'policy_document_id' => $policyDocument->id,
                'page_number' => $quotation->start_page,
                'end_page_number' => $quotation->end_page > $quotation->start_page ? $quotation->end_page : null,
                'start_offset' => $anchor['anchor_start_offset'] ?? 0,
                'end_offset' => $anchor['anchor_end_offset'] ?? 0,
                'extract' => $quotation->text,
                'color' => 'lightblue',
                'automatic' => false,
                'verified' => true,
                'import_quotation_id' => $quotation->id,
            ]);

            foreach ($scores as $priorityActionId => $scoreId) {
                $extract->priorityActions()->attach($priorityActionId, ['score_id' => $scoreId]);
            }

            return $extract;
        });
    }

    /**
     * @param  array<string, mixed>  $columns
     * @param  list<string>  $flags
     */
    private function finish(ImportQuotation $quotation, ImportQuotationStatus $status, array $columns, array $flags): ImportQuotationStatus
    {
        $quotation->forceFill($columns + ['status' => $status, 'flags' => $flags === [] ? null : array_values(array_unique($flags))])->save();

        return $status;
    }
}
