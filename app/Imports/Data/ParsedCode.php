<?php

namespace App\Imports\Data;

use InvalidArgumentException;

final readonly class ParsedCode
{
    /** @param  array<int, string>  $groups  names of the code groups it belongs to */
    public function __construct(
        public string $sourceId,
        public string $name,
        public array $groups = [],
        public ?string $description = null,
    ) {
        if ($sourceId === '') {
            throw new InvalidArgumentException('A code needs a source id.');
        }
    }
}
