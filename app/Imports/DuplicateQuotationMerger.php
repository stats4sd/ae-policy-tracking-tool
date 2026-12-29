<?php

namespace App\Imports;

use App\Imports\Data\ParsedProject;

/**
 * Moves the quotations of duplicate documents to the document that is kept (spec 6.3): a duplicate PDF is imported
 * once, and the quotations of both source documents attach to it. A quotation that repeats one already on the kept
 * document (same position and text) is not staged again: its codes are added to the first one (spec 11).
 */
class DuplicateQuotationMerger
{
    /**
     * @param  array<string, string>  $documentRefs  source id of a quotation => source ref of the document it is staged on
     * @param  array<string, string>  $survivors  source id of a quotation => source id of the quotation it is staged as (itself, unless it repeats an earlier one)
     * @param  int  $moved  quotations of duplicate documents that are staged on the kept document
     * @param  int  $repeated  quotations of duplicate documents that repeat another and only add their codes to it
     */
    private function __construct(
        public readonly array $documentRefs,
        public readonly array $survivors,
        public readonly int $moved,
        public readonly int $repeated,
    ) {}

    public static function for(ParsedProject $project): self
    {
        $duplicates = DocumentDeduplicator::duplicates($project->documents);

        $documentRefs = [];
        $survivors = [];
        $seen = [];
        $moved = 0;
        $repeated = 0;

        // Quotations of kept documents first, so that a repeated quotation always survives on its own document.
        $ordered = [];
        foreach ($project->quotations as $quotation) {
            $ordered[isset($duplicates[$quotation->documentRef]) ? 1 : 0][] = $quotation;
        }

        foreach ([...($ordered[0] ?? []), ...($ordered[1] ?? [])] as $quotation) {
            $isOnDuplicate = isset($duplicates[$quotation->documentRef]);
            $documentRef = $duplicates[$quotation->documentRef] ?? $quotation->documentRef;
            $documentRefs[$quotation->sourceGuid] = $documentRef;

            $key = implode("\0", [$documentRef, $quotation->startPage, $quotation->endPage, $quotation->startIndex, $quotation->endIndex, md5($quotation->text)]);
            if ($isOnDuplicate && isset($seen[$key])) {
                $survivors[$quotation->sourceGuid] = $seen[$key];
                $repeated++;

                continue;
            }

            $seen[$key] ??= $quotation->sourceGuid;
            $survivors[$quotation->sourceGuid] = $quotation->sourceGuid;
            if ($isOnDuplicate) {
                $moved++;
            }
        }

        return new self($documentRefs, $survivors, $moved, $repeated);
    }

    /** Whether the quotation gets a staging row of its own. */
    public function isStaged(string $quotationId): bool
    {
        return $this->survivors[$quotationId] === $quotationId;
    }
}
