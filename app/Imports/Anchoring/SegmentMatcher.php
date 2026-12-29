<?php

namespace App\Imports\Anchoring;

/**
 * Finds one page segment of a quotation in the platform's page content (spec 7, method steps 1 to 4).
 *
 * 1. Fold both texts (NormalisedText).
 * 2. Whole segment found: exact. Several matches: the one closest to where the source put it.
 * 3. Otherwise match line by line, using the source's line breaks. A line that is not found is cut in halves and
 *    each half is tried. The matches that keep the source's order and stay close together are chosen, and the span
 *    runs from the first to the last of them.
 * 4. Grade by the share found and the length of the span.
 */
class SegmentMatcher
{
    /** Pieces shorter than this (letters and digits) are not searched for over the whole page. */
    private const MIN_PIECE = 16;

    /** Shortest piece tried in the gap between two matches that were found. */
    private const MIN_GAP_PIECE = 4;

    private const HIGH_FOUND = 0.85;

    private const HIGH_SPAN = 1.5;

    private const APPROXIMATE_FOUND = 0.5;

    /** A span longer than this many times the segment says the pieces matched in unrelated places. */
    private const MAX_SPAN = 3.0;

    private const MAX_OCCURRENCES = 25;

    /**
     * @param  string|null  $edge  'first' for the first page of a quotation that crosses pages (it ends at the page's
     *                             bottom, where a running footer may sit), 'last' for the last page (it starts at the
     *                             top, where a running header may sit), null otherwise
     */
    public function match(NormalisedText $page, TextSegment $segment, ?string $edge = null): SegmentMatch
    {
        $whole = NormalisedText::from($segment->text);
        $total = $whole->length;

        if ($total === 0 || $page->length === 0) {
            return new SegmentMatch(AnchorTier::PageOnly, null, null, 0.0, $total);
        }

        // Step 2: the whole segment.
        $at = $this->atTheEdge($page, $page->find($whole->text, self::MAX_OCCURRENCES), $total, $edge);
        if ($at !== []) {
            $start = $this->closest($at, $segment->expectedRatio, $page->length);

            return new SegmentMatch(AnchorTier::Exact, $page->starts[$start], $page->ends[$start + $total - 1], 1.0, $total);
        }

        // Step 2b: the whole segment but for a few stray characters at either end (a footnote number, a bullet that the
        // page has elsewhere).
        $trimmed = $this->trimmedEnds($page, $whole, $segment->expectedRatio, $edge);
        if ($trimmed !== null) {
            return $trimmed;
        }

        // Step 3: line by line.
        $lines = [];
        foreach (preg_split('/\R/u', $segment->text) ?: [] as $line) {
            $folded = NormalisedText::from($line);
            if ($folded->length > 0) {
                $lines[] = $folded->text;
            }
        }

        $chain = $this->bestChain($page, $this->pieces($page, $lines), $total, $segment->expectedRatio);
        $chain = $this->fillGaps($page, $this->unmatched($lines, $chain), $chain);

        if ($chain === []) {
            return new SegmentMatch(AnchorTier::PageOnly, null, null, 0.0, $total);
        }

        // A running header or footer that Atlas read and the platform left out is not part of what was quoted.
        $total -= $this->edgeNoise($lines, $chain, $edge);
        $found = min(1.0, array_sum(array_column($chain, 'length')) / max(1, $total));
        $first = $chain[0];
        $last = $chain[count($chain) - 1];
        $span = $last['position'] + $last['length'] - $first['position'];

        // Step 4: grade.
        $tier = match (true) {
            $found >= self::HIGH_FOUND && $span <= self::HIGH_SPAN * $total => AnchorTier::High,
            $found >= self::APPROXIMATE_FOUND && $span <= self::MAX_SPAN * $total => AnchorTier::Approximate,
            default => AnchorTier::PageOnly,
        };

        // A match that is not where the segment must be (the top of a last page, the bottom of a first one) is a coincidence.
        if ($tier !== AnchorTier::PageOnly
            && $this->atTheEdge($page, [$first['position']], $last['position'] + $last['length'] - $first['position'], $edge) === []) {
            $tier = AnchorTier::PageOnly;
        }

        if ($tier === AnchorTier::PageOnly) {
            return new SegmentMatch(AnchorTier::PageOnly, null, null, $found, $total);
        }

        return new SegmentMatch($tier, $page->starts[$first['position']], $page->ends[$last['position'] + $last['length'] - 1], $found, $total);
    }

    /**
     * How far from the edge of the page a segment may be and still count as being at it, in letters and digits: room for
     * a running header or a heading that the source read and the platform left out, or the other way round.
     */
    private const EDGE_TOLERANCE = 400;

    /**
     * Keeps the matches that are where the segment has to be. A last segment starts at the top of its page and a first
     * one ends at the bottom of its page, so a match somewhere in the middle is a coincidence (a three-letter segment
     * such as "CAP." occurs in many places).
     *
     * @param  list<int>  $positions  where the match starts, in letters and digits
     * @param  int  $length  length of the match, in letters and digits
     * @return list<int>
     */
    private function atTheEdge(NormalisedText $page, array $positions, int $length, ?string $edge): array
    {
        if ($edge === null) {
            return $positions;
        }

        return array_values(array_filter($positions, fn (int $start): bool => $edge === 'last'
            ? $start <= self::EDGE_TOLERANCE
            : $start + $length >= $page->length - self::EDGE_TOLERANCE));
    }

    /** Longest run of stray characters taken off either end of a segment that is otherwise found whole. */
    private const MAX_TRIM = 6;

    /** Shortest segment that is still searched with its ends trimmed. */
    private const MIN_TRIMMED = 20;

    /** Longest line (letters and digits) that counts as a running header or footer. */
    private const NOISE_LINE = 90;

    /** Most lines taken off as header or footer. */
    private const NOISE_LINES = 3;

    private function trimmedEnds(NormalisedText $page, NormalisedText $whole, ?float $ratio, ?string $edge): ?SegmentMatch
    {
        $total = $whole->length;
        if ($total < self::MIN_TRIMMED + 2) {
            return null;
        }
        $chars = preg_split('//u', $whole->text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $best = null;
        for ($lead = 0; $lead <= self::MAX_TRIM; $lead++) {
            for ($tail = 0; $tail <= self::MAX_TRIM; $tail++) {
                if ($lead + $tail === 0 || $total - $lead - $tail < self::MIN_TRIMMED) {
                    continue;
                }
                $needle = implode('', array_slice($chars, $lead, $total - $lead - $tail));
                $at = $this->atTheEdge($page, $page->find($needle, self::MAX_OCCURRENCES), $total - $lead - $tail, $edge);
                if ($at === []) {
                    continue;
                }
                $kept = $total - $lead - $tail;
                if ($best === null || $kept > $best['kept']) {
                    $best = ['kept' => $kept, 'at' => $at];
                }
            }
        }
        if ($best === null) {
            return null;
        }

        $start = $this->closest($best['at'], $ratio, $page->length);
        $found = $best['kept'] / $total;

        return new SegmentMatch(
            $found >= self::HIGH_FOUND ? AnchorTier::High : AnchorTier::Approximate,
            $page->starts[$start],
            $page->ends[$start + $best['kept'] - 1],
            $found,
            $total,
        );
    }

    /**
     * The letters and digits of the lines at the edge of the segment that were not found and are short enough to be a
     * running header (at the top of a last segment) or footer (at the bottom of a first one).
     *
     * @param  list<string>  $lines
     * @param  list<array{position: int, length: int, text: string}>  $chain
     */
    private function edgeNoise(array $lines, array $chain, ?string $edge): int
    {
        if ($edge === null || $chain === []) {
            return 0;
        }

        $covered = array_column($chain, 'text');
        $isCovered = [];
        foreach ($lines as $i => $line) {
            $isCovered[$i] = false;
            foreach ($covered as $k => $text) {
                if (str_contains($line, $text)) {
                    unset($covered[$k]);
                    $isCovered[$i] = true;
                    break;
                }
            }
        }

        $order = $edge === 'last' ? array_keys($lines) : array_reverse(array_keys($lines));
        $noise = 0;
        $taken = 0;
        foreach ($order as $i) {
            $length = mb_strlen($lines[$i], 'UTF-8');
            if ($isCovered[$i] || $length > self::NOISE_LINE || $taken >= self::NOISE_LINES) {
                break;
            }
            $noise += $length;
            $taken++;
        }

        return $noise;
    }

    /**
     * Every line that is long enough, and for a line that is not found, its halves, with each place it occurs.
     *
     * @param  list<string>  $lines
     * @return list<array{index: int, text: string, length: int, at: list<int>}>
     */
    private function pieces(NormalisedText $page, array $lines): array
    {
        $pieces = [];
        $index = 0;

        $add = function (string $text) use (&$add, &$pieces, &$index, $page): void {
            $length = mb_strlen($text, 'UTF-8');
            if ($length < self::MIN_PIECE) {
                return;
            }
            $at = $page->find($text, self::MAX_OCCURRENCES);
            if ($at !== []) {
                $pieces[] = ['index' => $index++, 'text' => $text, 'length' => $length, 'at' => $at];

                return;
            }
            if ($length >= 2 * self::MIN_PIECE) {
                $half = intdiv($length, 2);
                $add(mb_substr($text, 0, $half, 'UTF-8'));
                $add(mb_substr($text, $half, null, 'UTF-8'));
            }
        };

        foreach ($lines as $line) {
            $add($line);
        }

        return $pieces;
    }

    /**
     * The heaviest run of pieces that keeps the source's order, does not overlap and stays inside a window around
     * the first one (dynamic programming over pieces and their places).
     *
     * @param  list<array{index: int, text: string, length: int, at: list<int>}>  $pieces
     * @return list<array{position: int, length: int, text: string}>
     */
    private function bestChain(NormalisedText $page, array $pieces, int $total, ?float $ratio): array
    {
        $nodes = [];
        foreach ($pieces as $piece) {
            foreach ($piece['at'] as $position) {
                $nodes[] = ['i' => $piece['index'], 'position' => $position, 'length' => $piece['length'], 'text' => $piece['text']];
            }
        }
        if ($nodes === []) {
            return [];
        }

        usort($nodes, fn (array $a, array $b): int => [$a['i'], $a['position']] <=> [$b['i'], $b['position']]);

        $window = (int) (self::MAX_SPAN * $total) + 200;
        $score = [];
        $from = [];
        $begin = [];
        foreach ($nodes as $n => $node) {
            $score[$n] = $node['length'];
            $from[$n] = null;
            $begin[$n] = $node['position'];
            for ($m = 0; $m < $n; $m++) {
                $prev = $nodes[$m];
                if ($prev['i'] < $node['i']
                    && $node['position'] >= $prev['position'] + $prev['length']
                    && $window >= $node['position'] + $node['length'] - $begin[$m]
                    && $score[$n] < $score[$m] + $node['length']) {
                    $score[$n] = $score[$m] + $node['length'];
                    $from[$n] = $m;
                    $begin[$n] = $begin[$m];
                }
            }
        }

        // The best chain by weight. On a tie, the one closest to where the source put the quotation.
        $best = null;
        foreach ($nodes as $n => $node) {
            $closeness = $ratio === null ? 0.0 : abs($begin[$n] / max(1, $page->length) - $ratio);
            if ($best === null || $score[$n] > $score[$best[0]] || ($score[$n] === $score[$best[0]] && $closeness < $best[1])) {
                $best = [$n, $closeness];
            }
        }

        $chain = [];
        for ($n = $best[0]; $n !== null; $n = $from[$n]) {
            array_unshift($chain, ['position' => $nodes[$n]['position'], 'length' => $nodes[$n]['length'], 'text' => $nodes[$n]['text']]);
        }

        return $chain;
    }

    /**
     * The lines of the segment that no piece of the chain covers (short lines, and lines that were cut and not found).
     *
     * @param  list<string>  $lines
     * @param  list<array{position: int, length: int, text: string}>  $chain
     * @return list<string>
     */
    private function unmatched(array $lines, array $chain): array
    {
        $covered = array_column($chain, 'text');
        $rest = [];
        foreach ($lines as $line) {
            $inside = false;
            foreach ($covered as $i => $text) {
                if (str_contains($line, $text)) {
                    unset($covered[$i]);
                    $inside = true;
                    break;
                }
            }
            if (! $inside) {
                $rest[] = $line;
            }
        }

        return $rest;
    }

    /**
     * Tries the lines that are still missing in the gap where they should be, which allows shorter pieces than the
     * search over the whole page. Only extends the chain's coverage, never moves its ends.
     *
     * @param  list<string>  $missing
     * @param  list<array{position: int, length: int, text: string}>  $chain
     * @return list<array{position: int, length: int, text: string}>
     */
    private function fillGaps(NormalisedText $page, array $missing, array $chain): array
    {
        if ($chain === [] || $missing === []) {
            return $chain;
        }

        $first = $chain[0]['position'];
        $last = $chain[count($chain) - 1];
        $end = $last['position'] + $last['length'];

        foreach ($missing as $text) {
            $length = mb_strlen($text, 'UTF-8');
            if ($length < self::MIN_GAP_PIECE) {
                continue;
            }
            $at = $page->find($text, 1, $first, $end);
            if ($at !== []) {
                $chain[] = ['position' => $at[0], 'length' => $length, 'text' => $text];
            }
        }

        usort($chain, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return $chain;
    }

    /** @param list<int> $positions */
    private function closest(array $positions, ?float $ratio, int $pageLength): int
    {
        if ($ratio === null || count($positions) === 1) {
            return $positions[0];
        }

        usort($positions, fn (int $a, int $b): int => abs($a / max(1, $pageLength) - $ratio) <=> abs($b / max(1, $pageLength) - $ratio));

        return $positions[0];
    }
}
