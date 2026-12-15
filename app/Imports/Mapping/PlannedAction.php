<?php

namespace App\Imports\Mapping;

use App\Models\DefaultPriorityAction;
use App\Models\ImportCode;
use App\Models\PriorityAction;

/**
 * What confirming the mapping does for one priority action code: update the assessment's own action `$existing`, or
 * create a new one when there is none. Codes merged into this one add their quotations to the same action.
 */
final class PlannedAction
{
    /** @param list<ImportCode> $merged */
    public function __construct(
        public readonly ImportCode $code,
        public readonly ?PriorityAction $existing,
        public readonly ?DefaultPriorityAction $default,
        public readonly string $proposedCode,
        public readonly string $shortName,
        public readonly string $name,
        public readonly array $merged = [],
    ) {}
}
