<?php

namespace App\Support\Dashboard;

use App\Enums\OpeningType;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;

/**
 * One opening found in the evidence: a priority action or a policy document where the scores suggest the team could
 * write a recommended action. Renewal windows are about a document, every other kind about a priority action.
 */
readonly class EntryPoint
{
    public function __construct(
        public OpeningType $type,
        public string $headline,
        public string $suggestion,
        public int|float $weight,
        public ?PriorityAction $priorityAction = null,
        public ?PolicyDocument $policyDocument = null,
    ) {}

    public function title(): string
    {
        return $this->priorityAction?->display_name ?? $this->policyDocument->display_title;
    }
}
