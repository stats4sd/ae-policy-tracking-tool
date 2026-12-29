<?php

namespace App\Imports\Data;

/** One code applied to one quotation. */
final readonly class ParsedCoding
{
    public function __construct(
        public string $codeId,
        public string $quotationId,
    ) {}
}
