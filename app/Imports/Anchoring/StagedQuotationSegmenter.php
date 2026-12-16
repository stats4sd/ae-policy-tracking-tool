<?php

namespace App\Imports\Anchoring;

use App\Models\ImportQuotation;

/**
 * Cuts a staged quotation into one segment for each page it covers (spec 7, cross-page quotations), from the source's
 * page texts that staging keeps. Without page texts or indexes, the whole text is one segment on the first page.
 */
class StagedQuotationSegmenter
{
    /**
     * @param  array<int, string>  $sourcePages  page number => the source's text for that page
     * @return list<TextSegment>
     */
    public function segments(ImportQuotation $quotation, array $sourcePages): array
    {
        return $this->cut((int) $quotation->start_page, (int) $quotation->end_page, $quotation->start_index, $quotation->end_index, (string) $quotation->text, $sourcePages);
    }

    /**
     * The same from plain values, for a quotation that is not staged yet.
     *
     * @param  array<int, string>  $sourcePages  page number => the source's text for that page
     * @return list<TextSegment>
     */
    public function cut(int $start, int $endPage, ?int $from, ?int $to, string $text, array $sourcePages): array
    {
        $end = max($start, $endPage);

        $single = [new TextSegment($start, $text, $this->ratio($from, $sourcePages[$start] ?? null))];

        if ($end === $start) {
            return $single;
        }

        // Every page of a cross-page quotation must have its source text and the two indexes, or it cannot be cut.
        if ($from === null || $to === null) {
            return $single;
        }
        for ($p = $start; $p <= $end; $p++) {
            if (! isset($sourcePages[$p])) {
                return $single;
            }
        }

        $segments = [new TextSegment($start, mb_substr($sourcePages[$start], $from - 1, null, 'UTF-8'), $this->ratio($from, $sourcePages[$start]))];
        for ($p = $start + 1; $p < $end; $p++) {
            $segments[] = new TextSegment($p, $sourcePages[$p]);
        }
        $segments[] = new TextSegment($end, mb_substr($sourcePages[$end], 0, $to, 'UTF-8'), $this->ratio($to, $sourcePages[$end]));

        return $segments;
    }

    private function ratio(?int $index, ?string $page): ?float
    {
        if ($index === null || $page === null || $page === '') {
            return null;
        }

        return min(1.0, max(0.0, ($index - 1) / mb_strlen($page, 'UTF-8')));
    }
}
