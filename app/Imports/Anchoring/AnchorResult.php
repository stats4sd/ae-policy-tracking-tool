<?php

namespace App\Imports\Anchoring;

/**
 * Where a quotation goes on the platform: its start offset on its first page and its end offset on its last page
 * (both 0 when it could not be located), how sure the match is, and the review flag that follows.
 */
final readonly class AnchorResult
{
    /** @param list<array{page: int, tier: string, found: float, length: int, dropped: bool}> $segments */
    public function __construct(
        public AnchorTier $tier,
        public int $startOffset,
        public int $endOffset,
        public array $segments = [],
    ) {}

    /** @return list<string> */
    public function flags(): array
    {
        $flag = $this->tier->flag();

        return $flag === null ? [] : [$flag];
    }
}
