<?php

namespace App\Imports\Mapping;

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Models\DefaultPriorityAction;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\Score;
use Illuminate\Support\Collection;

/**
 * Works out what confirming an import's mapping would do, and checks the rules of spec 6.3 and 11. It only reads.
 * The same plan is used to show the person what is wrong and, when nothing is, to apply the mapping.
 */
class MappingPlanner
{
    public function plan(Import $import): MappingPlan
    {
        $import->loadMissing('assessment');

        /** @var Collection<int, ImportCode> $codes */
        $codes = $import->codes()->orderBy('id')->get()->keyBy('id');
        $assessmentActions = $import->assessment->priorityActions()->orderBy('id')->get();
        $actionsById = $assessmentActions->keyBy('id');
        $actionsByDefault = $assessmentActions->whereNotNull('default_priority_action_id')->unique('default_priority_action_id')->keyBy('default_priority_action_id');
        $defaults = DefaultPriorityAction::all()->keyBy('id');

        $problems = [];
        $notices = [];
        $problem = function (?ImportCode $code, string $message) use (&$problems): void {
            $problems[] = ['code_id' => $code?->id, 'message' => $code !== null ? "{$code->name}: {$message}" : $message];
        };
        $notice = function (?ImportCode $code, string $message) use (&$notices): void {
            $notices[] = ['code_id' => $code?->id, 'message' => $code !== null ? "{$code->name}: {$message}" : $message];
        };

        if ($codes->isEmpty()) {
            $problem(null, 'The import has no codes.');
        }

        // Every code has to be decided.
        foreach ($codes as $code) {
            if ($code->target_type === ImportCodeTarget::Unmapped) {
                $problem($code, 'choose what it becomes, or ignore it.');
            } elseif (in_array($code->match_status, [ImportMatchStatus::Suggested, ImportMatchStatus::New], true) && $code->confirmed_at === null) {
                $problem($code, 'check the proposal and confirm it. '.$code->match_reason);
            }
        }

        foreach ($codes as $code) {
            if (in_array($code->target_type, [ImportCodeTarget::Score, ImportCodeTarget::Constraint], true)
                && ($code->score_id === null || ! Score::whereKey($code->score_id)->exists())) {
                $problem($code, 'choose a score.');
            }
        }

        // Priority action codes: merged ones go into another code's action, the rest become or update an action.
        $actionCodes = $codes->filter(fn (ImportCode $c) => $c->target_type === ImportCodeTarget::PriorityAction);
        $primaries = $actionCodes->filter(fn (ImportCode $c) => $c->merge_into_import_code_id === null);
        $mergedInto = [];
        foreach ($actionCodes->filter(fn (ImportCode $c) => $c->merge_into_import_code_id !== null) as $merged) {
            $target = $primaries->get($merged->merge_into_import_code_id);
            if ($target === null || $target->id === $merged->id) {
                $problem($merged, 'it is merged into a code that is not a priority action of this import (or into itself).');

                continue;
            }
            $mergedInto[$target->id][] = $merged;
            $notice($merged, "merged into {$target->name}: the action gets the quotations of both ({$target->quotation_count} + {$merged->quotation_count}).");
        }

        $planned = [];
        $seenCodes = [];
        $seenExisting = [];
        $seenDefaults = [];
        foreach ($primaries as $code) {
            $proposed = trim((string) $code->proposed_code);
            $short = trim((string) $code->proposed_short_name);
            $name = trim((string) $code->proposed_name);

            if (preg_match('/^[1-5]\.\d{1,4}$/', $proposed) !== 1) {
                $problem($code, $proposed === '' ? 'it needs a code such as 3.4 (recommendation 1 to 5, a dot, then a number).' : "the code '{$proposed}' must look like 3.4: recommendation 1 to 5, a dot, then a number.");
            }
            if ($short === '') {
                $problem($code, 'it needs a short name.');
            }

            $existing = $code->priority_action_id !== null ? $actionsById->get($code->priority_action_id) : null;
            $default = $code->default_priority_action_id !== null ? $defaults->get($code->default_priority_action_id) : null;
            if ($existing === null && $default !== null) {
                $existing = $actionsByDefault->get($default->id);
            }

            if ($proposed !== '') {
                if (isset($seenCodes[$proposed])) {
                    $problem($code, "the code {$proposed} is also used by {$seenCodes[$proposed]}. Renumber one of them or merge them.");
                }
                $seenCodes[$proposed] ??= $code->name;
            }
            if ($existing !== null) {
                if (isset($seenExisting[$existing->id])) {
                    $problem($code, "it updates the same action as {$seenExisting[$existing->id]}. Merge the two codes or unlink one.");
                }
                $seenExisting[$existing->id] ??= $code->name;
            }
            if ($default !== null) {
                if (isset($seenDefaults[$default->id])) {
                    $problem($code, "it is linked to the same default action ({$default->code}) as {$seenDefaults[$default->id]}. Merge the two codes or unlink one.");
                }
                $seenDefaults[$default->id] ??= $code->name;
            }

            // Notices that a person should read before confirming.
            if ($default !== null && preg_match('/^(\d+)\./', $proposed, $m) === 1 && (int) $m[1] !== (int) $default->recommendation_id) {
                $notice($code, "{$proposed} counts towards recommendation {$m[1]}, but default action {$default->code} it is linked to is under recommendation {$default->recommendation_id}. Confirm, or renumber it.");
            }
            foreach ($code->group_names ?? [] as $group) {
                if (preg_match('/^\s*(\d+)\./', (string) $group, $g) === 1) {
                    if (preg_match('/^(\d+)\./', $proposed, $m) === 1 && (int) $g[1] !== (int) $m[1]) {
                        $notice($code, "its number ({$proposed}) disagrees with its code group '{$group}'. The number wins.");
                    }
                    break;
                }
            }

            $planned[] = new PlannedAction($code, $existing, $default, $proposed, $short, $name !== '' ? $name : $short, $mergedInto[$code->id] ?? []);
        }

        // Actions of the assessment that no code uses: removed, unless kept by choice or in use.
        $targeted = array_flip(array_map(fn (PlannedAction $p) => $p->existing?->id, array_filter($planned, fn (PlannedAction $p) => $p->existing !== null)));
        $keep = array_flip(array_map('intval', $import->kept_priority_action_ids ?? []));
        $removals = $keptUnused = $keptInUse = [];
        foreach ($assessmentActions as $action) {
            if (isset($targeted[$action->id])) {
                continue;
            }
            if (isset($keep[$action->id])) {
                $keptUnused[] = $action;
            } elseif ($action->isInUse()) {
                $keptInUse[] = $action;
                $notice(null, "Priority action {$action->code} is not used by any code, but it has extracts, statements or themes, so it stays.");
            } else {
                $removals[] = $action;
            }
        }

        // A code that stays on an action nobody maps must not collide with a new code.
        foreach (array_merge($keptUnused, $keptInUse) as $action) {
            if (isset($seenCodes[$action->code])) {
                $problem(null, "Code {$action->code} would belong to both '{$seenCodes[$action->code]}' and the existing action '{$action->short_name}'. Renumber the code, or remove or merge that action.");
            }
        }

        return new MappingPlan($planned, $removals, $keptUnused, $keptInUse, $problems, $notices);
    }
}
