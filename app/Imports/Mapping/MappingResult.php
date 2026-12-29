<?php

namespace App\Imports\Mapping;

/** What confirming a mapping did to the assessment's priority actions. */
final class MappingResult
{
    public function __construct(
        public readonly int $updated,
        public readonly int $created,
        public readonly int $removed,
        public readonly int $keptInUse,
    ) {}
}
