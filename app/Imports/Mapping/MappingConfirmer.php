<?php

namespace App\Imports\Mapping;

use App\Enums\ImportCodeTarget;
use App\Enums\ImportStatus;
use App\Imports\Exceptions\MappingNotConfirmable;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\ImportCodeAlias;
use App\Models\ImportDocumentGroupAlias;
use App\Models\PriorityAction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The human step of spec 6.3, as a service: checks the mapping, takes the snapshot of the assessment's priority
 * actions and keywords, changes the actions as confirmed, and remembers every choice as an alias. One transaction:
 * if anything fails, nothing changes.
 *
 * The import stays "awaiting mapping" with `mapping_confirmed_at` set. The build stage (spec 6.4) takes it from there.
 */
class MappingConfirmer
{
    public function __construct(
        private readonly MappingPlanner $planner,
        private readonly PrioritySnapshot $snapshots,
    ) {}

    /**
     * @throws AuthorizationException when the user is not an admin of the assessment or a platform admin
     * @throws LogicException when the import is not waiting for its mapping, or was already confirmed
     * @throws MappingNotConfirmable when a rule is broken
     */
    public function confirm(Import $import, User $by): MappingResult
    {
        return DB::transaction(function () use ($import, $by): MappingResult {
            // Lock the assessment, then the import, so two confirmations cannot interleave.
            $assessment = Assessment::whereKey($import->assessment_id)->lockForUpdate()->firstOrFail();
            $import = Import::whereKey($import->id)->lockForUpdate()->firstOrFail();

            if (! $by->isAssessmentAdmin($assessment)) {
                throw new AuthorizationException('Only the assessment\'s admins and platform admins can confirm a mapping.');
            }
            if ($import->status !== ImportStatus::AwaitingMapping || $import->isMappingConfirmed()) {
                throw new LogicException("The mapping of this import cannot be confirmed: it is {$import->status->value}".($import->isMappingConfirmed() ? ' and already confirmed.' : '.'));
            }

            $plan = $this->planner->plan($import);
            if (! $plan->canConfirm()) {
                throw new MappingNotConfirmable($plan);
            }

            $snapshot = $this->snapshots->take($assessment);

            $actionIds = $this->applyPriorityActions($import, $assessment, $plan);
            $this->recordCodes($import, $actionIds, $by);
            $this->rememberCodes($import, $plan);
            $this->rememberDocumentGroups($import);

            $import->update(['priority_action_snapshot' => $snapshot, 'mapping_confirmed_at' => now()]);

            return new MappingResult(
                updated: count(array_filter($plan->actions, fn (PlannedAction $p) => $p->existing !== null)),
                created: count(array_filter($plan->actions, fn (PlannedAction $p) => $p->existing === null)),
                removed: count($plan->removals),
                keptInUse: count($plan->keptInUse),
            );
        });
    }

    /**
     * Removes, renames and creates the assessment's priority actions.
     *
     * @return array<int, int> import code id => priority action id (merged codes get the action of the code they merge into)
     */
    private function applyPriorityActions(Import $import, Assessment $assessment, MappingPlan $plan): array
    {
        foreach ($plan->removals as $action) {
            $action->searchTerms()->delete();
            $action->delete();
        }

        // Codes can swap between actions (1.2 to 1.3 while 1.3 becomes 1.2), and the code is unique in the assessment.
        // Park every action that changes its code on a code nobody uses, then set the final ones.
        foreach ($plan->actions as $planned) {
            if ($planned->existing !== null && $planned->existing->code !== $planned->proposedCode) {
                DB::table('priority_actions')->where('id', $planned->existing->id)->update(['code' => 'tmp-'.$planned->existing->id]);
            }
        }

        $ids = [];
        foreach ($plan->actions as $planned) {
            $fields = ['code' => $planned->proposedCode, 'short_name' => $planned->shortName, 'name' => $planned->name];

            if ($planned->existing !== null) {
                $action = $planned->existing;
                $action->fill($fields)->save();
            } else {
                /** @var PriorityAction $action */
                $action = $assessment->priorityActions()->create($fields + [
                    'default_priority_action_id' => $planned->default?->id,
                    'import_id' => $import->id,
                ]);
                // Linked to a default whose copy this assessment no longer has: it gets the default's keywords again.
                if ($planned->default !== null) {
                    foreach ($planned->default->defaultSearchTerms as $term) {
                        $assessment->searchTerms()->create(['priority_action_id' => $action->id, 'phrase' => $term->getTranslations('phrase')]);
                    }
                }
            }

            $ids[$planned->code->id] = $action->id;
            foreach ($planned->merged as $merged) {
                $ids[$merged->id] = $action->id;
            }
        }

        return $ids;
    }

    /** @param array<int, int> $actionIds */
    private function recordCodes(Import $import, array $actionIds, User $by): void
    {
        foreach ($import->codes()->get() as $code) {
            $code->forceFill([
                'priority_action_id' => $code->target_type === ImportCodeTarget::PriorityAction ? ($actionIds[$code->id] ?? null) : null,
                'confirmed_at' => $code->confirmed_at ?? now(),
                'confirmed_by_id' => $code->confirmed_by_id ?? $by->id,
            ])->save();
        }
    }

    /** Saves every confirmed code as an alias, so the next project with the same code names maps green. */
    private function rememberCodes(Import $import, MappingPlan $plan): void
    {
        $planned = collect($plan->actions)->keyBy(fn (PlannedAction $p) => $p->code->id);

        foreach ($import->codes()->get() as $code) {
            if ($code->merge_into_import_code_id !== null) {
                continue; // a merge is a decision about this project, not about the code name
            }

            $values = match ($code->target_type) {
                ImportCodeTarget::PriorityAction => [
                    'default_priority_action_id' => $planned->get($code->id)?->default?->id,
                    'links_to_default' => $planned->get($code->id)?->default !== null,
                    'code' => $planned->get($code->id)?->proposedCode,
                    'short_name' => $planned->get($code->id)?->shortName,
                    'name' => $planned->get($code->id)?->name,
                    'score_id' => null,
                ],
                ImportCodeTarget::Score, ImportCodeTarget::Constraint => [
                    'default_priority_action_id' => null, 'links_to_default' => false, 'code' => null, 'short_name' => null, 'name' => null,
                    'score_id' => $code->score_id,
                ],
                default => [
                    'default_priority_action_id' => null, 'links_to_default' => false, 'code' => null, 'short_name' => null, 'name' => null,
                    'score_id' => null,
                ],
            };

            ImportCodeAlias::updateOrCreate(
                ['normalised_name' => NameMatcher::aliasKey($code->name)],
                ['target_type' => $code->target_type, 'source_import_id' => $import->id] + $values,
            );
        }
    }

    /** Saves a group-to-type pair when every included document of the group has the same type. */
    private function rememberDocumentGroups(Import $import): void
    {
        $byGroup = [];
        foreach ($import->documents()->where('include', true)->get() as $document) {
            foreach ($document->group_names ?? [] as $group) {
                $byGroup[NameMatcher::groupKey((string) $group)][] = $document->document_type_id;
            }
        }

        foreach ($byGroup as $key => $typeIds) {
            $distinct = array_unique($typeIds);
            if ($key !== '' && count($distinct) === 1 && $distinct[0] !== null) {
                ImportDocumentGroupAlias::updateOrCreate(['normalised_name' => $key], ['document_type_id' => $distinct[0], 'source_import_id' => $import->id]);
            }
        }
    }
}
