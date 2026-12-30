<?php

namespace App\Imports\Mapping;

use App\Models\PriorityAction;

/**
 * What confirming the mapping of an import would do, and what stops it. Built by MappingPlanner. A problem blocks
 * confirmation. A notice does not.
 */
final class MappingPlan
{
    /**
     * @param  list<PlannedAction>  $actions
     * @param  list<PriorityAction>  $removals  the assessment's actions that no code uses and that will be removed
     * @param  list<PriorityAction>  $keptUnused  actions that no code uses and that the person chose to keep
     * @param  list<PriorityAction>  $keptInUse  actions that no code uses but have extracts, statements or themes, so they stay
     * @param  list<array{code_id: int|null, message: string}>  $problems
     * @param  list<array{code_id: int|null, message: string}>  $notices
     */
    public function __construct(
        public readonly array $actions,
        public readonly array $removals,
        public readonly array $keptUnused,
        public readonly array $keptInUse,
        public readonly array $problems,
        public readonly array $notices,
    ) {}

    public function canConfirm(): bool
    {
        return $this->problems === [];
    }

    /** @return list<string> */
    public function problemMessages(): array
    {
        return array_map(fn (array $p): string => $p['message'], $this->problems);
    }
}
