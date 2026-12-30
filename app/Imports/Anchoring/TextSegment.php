<?php

namespace App\Imports\Anchoring;

/**
 * The part of a quotation that lies on one page. `$expectedRatio` is where on the page the source put it, from 0 (top)
 * to 1 (bottom), or null when unknown. It only decides between several equal matches.
 */
final readonly class TextSegment
{
    public function __construct(
        public int $page,
        public string $text,
        public ?float $expectedRatio = null,
    ) {}
}
