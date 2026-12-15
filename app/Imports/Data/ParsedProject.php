<?php

namespace App\Imports\Data;

use LogicException;

/**
 * The normalised project an adapter returns. Holds only quotations that carry at least one code: uncoded ones are
 * counted, not returned (spec 11). Construction checks that the pieces refer to each other correctly, so a faulty
 * adapter fails here and not halfway through writing staging rows.
 */
final readonly class ParsedProject
{
    /**
     * @param  array<int, ParsedDocument>  $documents
     * @param  array<int, ParsedCode>  $codes
     * @param  array<int, ParsedQuotation>  $quotations  coded quotations only
     * @param  array<int, ParsedCoding>  $codings
     * @param  int  $uncodedQuotationCount  quotations in the source with no code
     * @param  array<int, array{ref: string, document: string, reason: string}>  $unsupportedQuotations  coded quotations the adapter could not turn into text
     * @param  array<string, int>  $ignored  source elements that exist but are not imported, with counts (e.g. memos)
     * @param  array<int, string>  $warnings
     * @param  array<string, mixed>  $facts  source-specific details for the report (versions, user names, totals)
     */
    public function __construct(
        public string $sourceFormat,
        public string $sourceId,
        public string $sourceVersion,
        public string $name,
        public array $documents,
        public array $codes,
        public array $quotations,
        public array $codings,
        public int $uncodedQuotationCount = 0,
        public array $unsupportedQuotations = [],
        public array $ignored = [],
        public array $warnings = [],
        public array $facts = [],
    ) {
        $docRefs = $this->unique(array_map(fn (ParsedDocument $d) => $d->sourceRef, $documents), 'document reference');
        $this->unique(array_map(fn (ParsedDocument $d) => $d->sourceGuid, $documents), 'document id');
        $codeIds = $this->unique(array_map(fn (ParsedCode $c) => $c->sourceId, $codes), 'code id');
        $quotIds = $this->unique(array_map(fn (ParsedQuotation $q) => $q->sourceGuid, $quotations), 'quotation id');
        $this->unique(array_map(fn (ParsedQuotation $q) => $q->sourceRef, $quotations), 'quotation reference');

        foreach ($quotations as $q) {
            if (! isset($docRefs[$q->documentRef])) {
                throw new LogicException("Quotation {$q->sourceRef} refers to unknown document {$q->documentRef}.");
            }
        }

        $coded = [];
        $pairs = [];
        foreach ($codings as $c) {
            if (! isset($codeIds[$c->codeId])) {
                throw new LogicException("Coding refers to unknown code {$c->codeId}.");
            }
            if (! isset($quotIds[$c->quotationId])) {
                throw new LogicException("Coding refers to unknown quotation {$c->quotationId}.");
            }
            if (isset($pairs[$c->codeId."\0".$c->quotationId])) {
                throw new LogicException("Duplicate coding of {$c->quotationId} with {$c->codeId}.");
            }
            $pairs[$c->codeId."\0".$c->quotationId] = true;
            $coded[$c->quotationId] = true;
        }

        foreach ($quotations as $q) {
            if (! isset($coded[$q->sourceGuid])) {
                throw new LogicException("Quotation {$q->sourceRef} has no coding. Uncoded quotations are counted, not returned.");
            }
        }
    }

    /**
     * @param  array<int, string>  $values
     * @return array<string, true>
     */
    private function unique(array $values, string $what): array
    {
        $seen = [];
        foreach ($values as $v) {
            if (isset($seen[$v])) {
                throw new LogicException("Duplicate {$what}: {$v}.");
            }
            $seen[$v] = true;
        }

        return $seen;
    }
}
