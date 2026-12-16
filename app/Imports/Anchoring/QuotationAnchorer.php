<?php

namespace App\Imports\Anchoring;

/**
 * Anchors a quotation to the platform's page content (spec 7). The input is only text and page numbers, so it works
 * for any source: the segments of the quotation, one for each page it covers, and the page markdown by page number.
 *
 * Offsets in the result are UTF-16 code units into the raw page content, `start_offset` on the first page and
 * `end_offset` on the last (the viewer's convention, spec 5.6).
 */
class QuotationAnchorer
{
    /** A first or last segment shorter than this that cannot be found is a running header, footer or page number. */
    private const EDGE_NOISE_LENGTH = 60;

    /** @var array<string, NormalisedText> */
    private array $pageCache = [];

    public function __construct(private readonly SegmentMatcher $matcher = new SegmentMatcher) {}

    /**
     * @param  list<TextSegment>  $segments  in page order, at least one. A middle page is a whole segment.
     * @param  array<int, string>  $pages  page number => the platform's markdown for that page
     */
    public function anchor(array $segments, array $pages, ?string $cacheKey = null): AnchorResult
    {
        $count = count($segments);
        if ($count === 0) {
            return new AnchorResult(AnchorTier::PageOnly, 0, 0);
        }

        $matches = [];
        $report = [];
        foreach ($segments as $i => $segment) {
            $isEdge = $i === 0 || $i === $count - 1;
            if (! $isEdge) {
                // A middle page is shown whole, so it needs no position and is not matched.
                $report[] = ['page' => $segment->page, 'tier' => 'whole_page', 'found' => 1.0, 'length' => 0, 'dropped' => false];

                continue;
            }

            $content = $pages[$segment->page] ?? '';
            $match = $content === ''
                ? new SegmentMatch(AnchorTier::PageOnly, null, null, 0.0, NormalisedText::from($segment->text)->length)
                : $this->matcher->match($this->normalised($segment->page, $content, $cacheKey), $segment, $count === 1 ? null : ($i === 0 ? 'first' : 'last'));
            $matches[$i] = $match;
        }

        // One page: the segment decides.
        if ($count === 1) {
            $m = $matches[0];
            $report = [$this->row($segments[0], $m, false)];

            return $m->located()
                ? new AnchorResult($m->tier, $m->startOffset, $m->endOffset, $report)
                : new AnchorResult(AnchorTier::PageOnly, 0, 0, $report);
        }

        // Several pages: only the first and last segments carry offsets.
        $first = $matches[0];
        $last = $matches[$count - 1];
        $droppedFirst = ! $first->located() && $first->length < self::EDGE_NOISE_LENGTH;
        $droppedLast = ! $last->located() && $last->length < self::EDGE_NOISE_LENGTH;

        $rows = [$this->row($segments[0], $first, $droppedFirst)];
        foreach (array_slice($report, 0) as $middle) {
            $rows[] = $middle;
        }
        $rows[] = $this->row($segments[$count - 1], $last, $droppedLast);

        $firstUsable = $first->located();
        $lastUsable = $last->located();
        if (! $firstUsable && ! $lastUsable) {
            return new AnchorResult(AnchorTier::PageOnly, 0, 0, $rows);
        }

        // The tier follows the segments that were found. A long segment that was not found weakens it to approximate.
        $tier = null;
        foreach ([[$first, $firstUsable], [$last, $lastUsable]] as [$m, $usable]) {
            if ($usable) {
                $tier = $tier === null ? $m->tier : AnchorTier::worse($tier, $m->tier);
            }
        }
        $lostLong = (! $firstUsable && ! $droppedFirst) || (! $lastUsable && ! $droppedLast);
        if ($lostLong) {
            $tier = AnchorTier::worse($tier, AnchorTier::Approximate);
        }

        // A dropped first segment leaves nothing to highlight on the first page (the start is its end).
        $startOffset = $firstUsable ? $first->startOffset : self::utf16Length($pages[$segments[0]->page] ?? '');
        $endOffset = $lastUsable ? $last->endOffset : 0;

        return new AnchorResult($tier, $startOffset, $endOffset, $rows);
    }

    private function normalised(int $page, string $content, ?string $cacheKey): NormalisedText
    {
        if ($cacheKey === null) {
            return NormalisedText::from($content);
        }

        return $this->pageCache["{$cacheKey}:{$page}"] ??= NormalisedText::from($content);
    }

    /** Length in UTF-16 code units, which is what the viewer's string indexes count. */
    private static function utf16Length(string $text): int
    {
        return intdiv(strlen((string) mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** Forget the pages kept for a document. */
    public function forget(string $cacheKey): void
    {
        foreach (array_keys($this->pageCache) as $key) {
            if (str_starts_with($key, $cacheKey.':')) {
                unset($this->pageCache[$key]);
            }
        }
    }

    /** @return array{page: int, tier: string, found: float, length: int, dropped: bool} */
    private function row(TextSegment $segment, SegmentMatch $m, bool $dropped): array
    {
        return ['page' => $segment->page, 'tier' => $m->tier->value, 'found' => round($m->found, 3), 'length' => $m->length, 'dropped' => $dropped];
    }
}
