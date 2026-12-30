<?php

namespace App\Imports\Anchoring;

/** Where one segment was found on its page. Offsets are raw UTF-16 offsets into the page content. */
final readonly class SegmentMatch
{
    public function __construct(
        public AnchorTier $tier,
        public ?int $startOffset,
        public ?int $endOffset,
        /** Share of the segment's letters and digits that were found, 0 to 1. */
        public float $found,
        /** Letters and digits in the segment. */
        public int $length,
    ) {}

    public function located(): bool
    {
        return $this->tier !== AnchorTier::PageOnly;
    }
}
