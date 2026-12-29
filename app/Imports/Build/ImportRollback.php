<?php

namespace App\Imports\Build;

use App\Enums\ImportStatus;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\Import;
use App\Models\PolicyDocument;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Takes an import back (spec 6.6): deletes the extracts and policy documents it created, puts the assessment's
 * priority actions and keywords back as they were when the mapping was confirmed, and clears the staging rows. What
 * has been changed by people since is kept and listed. One transaction: if anything fails, nothing changes.
 */
class ImportRollback
{
    /**
     * @throws AuthorizationException when the user is not an admin of the assessment or a platform admin
     * @throws LogicException when the import was rolled back already, or a later import changed the priority actions
     */
    public function rollback(Import $import, User $by): RollbackResult
    {
        return DB::transaction(function () use ($import, $by): RollbackResult {
            $assessment = Assessment::whereKey($import->assessment_id)->lockForUpdate()->firstOrFail();
            $import = Import::whereKey($import->id)->lockForUpdate()->firstOrFail();

            if (! $by->isAssessmentAdmin($assessment)) {
                throw new AuthorizationException('Only the assessment\'s admins and platform admins can roll an import back.');
            }
            if ($import->status === ImportStatus::RolledBack) {
                throw new LogicException('This import was rolled back already.');
            }

            $newer = $this->newerImportThatChangedThePriorityActions($import);
            if ($newer !== null) {
                throw new LogicException("Import #{$newer->id} changed the priority actions after this one. Rolling this import back would overwrite them with the list from before both imports. Roll back import #{$newer->id} first.");
            }

            // First, so that a build job still waiting in the queue stops when it starts.
            $import->update(['status' => ImportStatus::RolledBack, 'rolled_back_at' => now()]);

            $extractsDeleted = $this->deleteExtracts($import);
            [$documentsDeleted, $documentsKept] = $this->deleteDocuments($import);
            [$restored, $deleted, $actionsKept] = $this->restorePriorityActions($import, $assessment);

            // The staging rows go. The original code names and comments are gone with them, which the spec accepts.
            $import->quotations()->delete();
            $import->documents()->delete();
            $import->codes()->delete();

            $result = new RollbackResult($extractsDeleted, $documentsDeleted, $documentsKept, $restored, $deleted, $actionsKept);
            $import->update(['report' => array_merge($import->report ?? [], ['rollback' => $result->toArray()])]);

            return $result;
        });
    }

    /**
     * Restoring this import's snapshot would undo what a later import did to the priority actions, and leave that
     * import's extracts and codes pointing at actions that are gone or renamed. Only when both confirmed a mapping.
     */
    private function newerImportThatChangedThePriorityActions(Import $import): ?Import
    {
        if ($import->priority_action_snapshot === null) {
            return null;
        }

        return Import::where('assessment_id', $import->assessment_id)
            ->where('id', '>', $import->id)
            ->where('status', '!=', ImportStatus::RolledBack->value)
            ->whereNotNull('priority_action_snapshot')
            ->orderBy('id')
            ->first();
    }

    private function deleteExtracts(Import $import): int
    {
        $ids = Extract::withTrashed()->whereIn('import_quotation_id', $import->quotations()->select('id'))->pluck('id')->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('extract_priority_action')->whereIn('extract_id', $chunk)->delete();
            Extract::withTrashed()->whereIn('id', $chunk)->forceDelete();
        }

        return count($ids);
    }

    /** @return array{0: int, 1: list<string>} */
    private function deleteDocuments(Import $import): array
    {
        $deleted = 0;
        $kept = [];

        foreach (PolicyDocument::where('import_id', $import->id)->get() as $document) {
            // Extracts that are left were added by people after the import.
            if ($document->extracts()->withTrashed()->exists()) {
                $document->update(['import_id' => null]);
                $kept[] = $document->name;

                continue;
            }
            $document->pages()->delete();
            $document->delete(); // the media library removes the PDF with it
            $deleted++;
        }

        return [$deleted, $kept];
    }

    /** @return array{0: int, 1: int, 2: list<string>} restored, deleted, kept */
    private function restorePriorityActions(Import $import, Assessment $assessment): array
    {
        $snapshot = $import->priority_action_snapshot;
        if ($snapshot === null) {
            return [0, 0, []]; // the mapping was never confirmed, so nothing was changed
        }

        $kept = [];
        $deleted = 0;

        // Actions the import created: gone, unless people use them now.
        foreach ($assessment->priorityActions()->where('import_id', $import->id)->get() as $action) {
            if ($action->isInUse()) {
                $kept[] = $action->code.' '.$action->short_name;

                continue;
            }
            $action->searchTerms()->delete();
            $action->delete();
            $deleted++;
        }
        $takenCodes = $assessment->priorityActions()->pluck('code', 'id')->all();

        $rows = collect($snapshot['priority_actions'] ?? [])->keyBy('id');
        $present = $assessment->priorityActions()->whereIn('id', $rows->keys())->pluck('id')->all();

        // Codes are unique in the assessment and can swap: park the actions whose code changes, then set the final ones.
        $final = [];
        foreach ($present as $id) {
            $row = $rows[$id];
            $clash = array_search($row['code'], $takenCodes, true);
            if ($clash !== false && $clash !== $id && ! in_array($clash, $present, true)) {
                // A kept action of the import holds this code: leave the code as it is now, revert the rest.
                $row['code'] = $takenCodes[$id];
                $kept[] = "{$takenCodes[$id]} (the code {$rows[$id]['code']} is taken by a kept action)";
            }
            $final[$id] = $row;
            if ($takenCodes[$id] !== $row['code']) {
                DB::table('priority_actions')->where('id', $id)->update(['code' => 'tmp-'.$id]);
            }
        }
        foreach ($final as $id => $row) {
            DB::table('priority_actions')->where('id', $id)->update(collect($row)->except('id')->all());
        }

        // Actions the mapping removed come back with their ids and keywords.
        $restored = count($final);
        $terms = collect($snapshot['search_terms'] ?? [])->groupBy('priority_action_id');
        foreach ($rows->except($present) as $id => $row) {
            if (in_array($row['code'], array_column(DB::table('priority_actions')->where('assessment_id', $assessment->id)->get(['code'])->all(), 'code'), true)) {
                $kept[] = "{$row['code']} {$row['short_name']} could not be put back: its code is taken";

                continue;
            }
            DB::table('priority_actions')->insert($row);
            foreach ($terms->get($id, []) as $term) {
                DB::table('search_terms')->insert($term);
            }
            $restored++;
        }

        return [$restored, $deleted, $kept];
    }
}
