<?php

namespace App\Imports\Build;

use App\Enums\ImportQuotationStatus;
use App\Enums\ImportStatus;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\ImportQuotation;
use App\Models\PriorityAction;
use App\Models\Score;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * What a person can do with the quotations that need review (spec 8, 6.6).
 *
 * A quotation with a blocking flag has no extract yet: the person pairs priority actions with scores and the extract
 * is created from the anchor kept in staging, or the quotation is skipped. A quotation with only anchor flags already
 * has its extract: the person accepts it, or removes the extract. Quotations are never changed silently, and the flags
 * stay on the row as a record of what was looked at.
 *
 * Any member of the assessment can review. Completing the import is for its admins and platform admins.
 */
class ImportReviewer
{
    public function __construct(private readonly QuotationExtractBuilder $extracts) {}

    /** Whether the quotation has no extract and waits for a decision (a blocking flag). */
    public static function isBlocking(ImportQuotation $quotation): bool
    {
        return $quotation->status === ImportQuotationStatus::NeedsReview && $quotation->extract_id === null;
    }

    /**
     * Creates the extract of a blocked quotation.
     *
     * @param  array<int, int|null>  $scores  score id (or null for no score) by priority action id; at least one pair
     *
     * @throws AuthorizationException
     * @throws LogicException when the quotation is not waiting for this decision
     * @throws InvalidArgumentException when a priority action is not the assessment's, or a score does not exist
     */
    public function resolve(ImportQuotation $quotation, array $scores, User $by): void
    {
        DB::transaction(function () use ($quotation, $scores, $by): void {
            $quotation = $this->lock($quotation, $by);
            if (! self::isBlocking($quotation)) {
                throw new LogicException('This quotation is not waiting for a decision.');
            }
            if ($scores === []) {
                throw new InvalidArgumentException('Choose at least one priority action.');
            }
            $import = $quotation->import;
            $policyDocument = $quotation->importDocument->policyDocument;
            if ($policyDocument === null) {
                throw new LogicException('The document of this quotation was not built.');
            }

            $actionIds = array_keys($scores);
            if (PriorityAction::where('assessment_id', $import->assessment_id)->whereIn('id', $actionIds)->count() !== count($actionIds)) {
                throw new InvalidArgumentException('A priority action does not belong to this assessment.');
            }
            $scoreIds = array_values(array_unique(array_filter($scores, fn ($id): bool => $id !== null)));
            if ($scoreIds !== [] && Score::whereIn('id', $scoreIds)->count() !== count($scoreIds)) {
                throw new InvalidArgumentException('A score does not exist.');
            }

            $extract = $this->extracts->createExtractWithScores($quotation, $policyDocument, [
                'anchor_start_offset' => $quotation->anchor_start_offset ?? 0,
                'anchor_end_offset' => $quotation->anchor_end_offset ?? 0,
            ], $scores);

            // Anchor flags stay open: the extract still needs a look at its highlight.
            $anchorFlags = array_values(array_filter($quotation->flags ?? [], fn (string $f): bool => $this->isAnchorFlag($f)));
            $quotation->forceFill([
                'extract_id' => $extract->id,
                'status' => $anchorFlags === [] ? ImportQuotationStatus::Resolved : ImportQuotationStatus::NeedsReview,
            ])->save();
        });
    }

    /** Leaves a quotation out of the import. A blocked one gets no extract. One that has an extract loses it. */
    public function skip(ImportQuotation $quotation, User $by): void
    {
        DB::transaction(function () use ($quotation, $by): void {
            $quotation = $this->lock($quotation, $by);
            if ($quotation->status !== ImportQuotationStatus::NeedsReview) {
                throw new LogicException('This quotation is not waiting for review.');
            }
            if ($quotation->extract_id !== null) {
                $this->deleteExtract($quotation);
            }
            $quotation->forceFill(['status' => ImportQuotationStatus::Skipped, 'extract_id' => null])->save();
        });
    }

    /** Accepts the highlight of a quotation whose extract exists. */
    public function accept(ImportQuotation $quotation, User $by): void
    {
        DB::transaction(function () use ($quotation, $by): void {
            $quotation = $this->lock($quotation, $by);
            if ($quotation->status !== ImportQuotationStatus::NeedsReview || $quotation->extract_id === null) {
                throw new LogicException('This quotation has no extract to accept.');
            }
            $quotation->forceFill(['status' => ImportQuotationStatus::Resolved])->save();
        });
    }

    /**
     * Accepts every extract of the import that waits only for a look at its highlight.
     *
     * @return int how many were accepted
     */
    public function acceptAll(Import $import, User $by): int
    {
        return DB::transaction(function () use ($import, $by): int {
            $this->authorize($import, $by);

            return $import->quotations()->where('status', ImportQuotationStatus::NeedsReview->value)->whereNotNull('extract_id')
                ->update(['status' => ImportQuotationStatus::Resolved->value]);
        });
    }

    /**
     * The quotations that still have no extract and need a decision. Completing is not possible while there are any.
     */
    public function blockingCount(Import $import): int
    {
        return $import->quotations()->where('status', ImportQuotationStatus::NeedsReview->value)->whereNull('extract_id')->count();
    }

    /**
     * Closes the import (spec 6.6). Open anchor flags may stay.
     *
     * @throws AuthorizationException
     * @throws LogicException
     */
    public function complete(Import $import, User $by): void
    {
        DB::transaction(function () use ($import, $by): void {
            $assessment = Assessment::whereKey($import->assessment_id)->lockForUpdate()->firstOrFail();
            $import = Import::whereKey($import->id)->lockForUpdate()->firstOrFail();
            if (! $by->isAssessmentAdmin($assessment)) {
                throw new AuthorizationException('Only the assessment\'s admins and platform admins can complete an import.');
            }
            if ($import->status !== ImportStatus::AwaitingReview) {
                throw new LogicException('Only an import that is waiting for review can be completed ('.$import->status->value.').');
            }
            if ($import->documents()->whereIn('build_status', ['pending', 'building'])->exists()) {
                throw new LogicException('Documents are still being built.');
            }
            $blocking = $this->blockingCount($import);
            if ($blocking > 0) {
                throw new LogicException("{$blocking} quotations still need a decision: pair them with priority actions, or skip them.");
            }

            $import->update(['status' => ImportStatus::Completed, 'completed_at' => now()]);
        });
    }

    private function isAnchorFlag(string $flag): bool
    {
        return in_array($flag, ['anchor_approximate', 'anchor_page_only', QuotationExtractBuilder::PAGE_COUNT_MISMATCH], true);
    }

    private function deleteExtract(ImportQuotation $quotation): void
    {
        $extract = $quotation->extract()->withTrashed()->first();
        if ($extract !== null) {
            DB::table('extract_priority_action')->where('extract_id', $extract->id)->delete();
            $extract->forceDelete();
        }
    }

    /** Re-reads the row under a lock and checks that the person may work on this import. */
    private function lock(ImportQuotation $quotation, User $by): ImportQuotation
    {
        $fresh = ImportQuotation::whereKey($quotation->id)->lockForUpdate()->firstOrFail();
        $this->authorize($fresh->import, $by);
        if ($fresh->import->status !== ImportStatus::AwaitingReview) {
            throw new LogicException('The import is not waiting for review.');
        }

        return $fresh;
    }

    private function authorize(Import $import, User $by): void
    {
        if (! $by->canAccessTenant($import->assessment)) {
            throw new AuthorizationException('Only members of the assessment can review an import.');
        }
    }
}
