<?php

namespace App\Console\Commands;

use App\Enums\ImportStatus;
use App\Imports\Mapping\ImportAutoMapper;
use App\Imports\Mapping\MappingPlan;
use App\Imports\Mapping\MappingPlanner;
use App\Models\DefaultPriorityAction;
use App\Models\Import;
use Illuminate\Console\Command;
use LogicException;

/**
 * Shows the proposed mapping of an import (codes, documents, what blocks confirmation), and can propose it again.
 * It never confirms anything: confirming is the human step (spec 6.3).
 */
class ImportMap extends Command
{
    protected $signature = 'import:map {import : The id of the import}
        {--rerun : Propose the mapping again from scratch (only before it is confirmed)}
        {--json : Print JSON instead of tables}';

    protected $description = 'Show the proposed code and document mapping of an import, optionally proposing it again';

    public function handle(ImportAutoMapper $mapper, MappingPlanner $planner): int
    {
        $import = Import::with('assessment')->find($this->argument('import'));
        if ($import === null) {
            $this->error("There is no import #{$this->argument('import')}.");

            return self::FAILURE;
        }

        if ($this->option('rerun')) {
            try {
                $mapper->run($import);
            } catch (LogicException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $import->refresh();
        }

        $codes = $import->codes()->orderBy('id')->get();
        $defaults = DefaultPriorityAction::pluck('code', 'id');
        $plan = $planner->plan($import);
        $documents = $import->documents()->with('documentType')->orderBy('id')->get();

        $data = [
            'import_id' => $import->id,
            'assessment_id' => $import->assessment_id,
            'status' => $import->status->value,
            'mapping_confirmed' => $import->isMappingConfirmed(),
            'summary' => $mapper->summary($import),
            'can_confirm' => $plan->canConfirm() && $import->status === ImportStatus::AwaitingMapping && ! $import->isMappingConfirmed(),
            'codes' => $codes->map(fn ($c) => [
                'name' => $c->name,
                'groups' => $c->group_names,
                'quotations' => $c->quotation_count,
                'target' => $c->target_type->value,
                'status' => $c->match_status->value,
                'proposed_code' => $c->proposed_code,
                'default_action' => $c->default_priority_action_id !== null ? $defaults->get($c->default_priority_action_id) : null,
                'score_id' => $c->score_id,
                'reason' => $c->match_reason,
            ])->all(),
            'unused_actions' => [
                'removed_on_confirm' => array_map(fn ($a) => "{$a->code} {$a->short_name}", $plan->removals),
                'kept_in_use' => array_map(fn ($a) => "{$a->code} {$a->short_name}", $plan->keptInUse),
                'kept_by_choice' => array_map(fn ($a) => "{$a->code} {$a->short_name}", $plan->keptUnused),
            ],
            'document_types' => $documents->groupBy(fn ($d) => $d->documentType->name ?? '(none)')->map->count()->all(),
            'problems' => $plan->problemMessages(),
            'notices' => array_map(fn (array $n) => $n['message'], $plan->notices),
        ];

        if ($this->option('json')) {
            $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->show($import, $data, $plan);

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $d */
    private function show(Import $import, array $d, MappingPlan $plan): void
    {
        $s = $d['summary'];
        $this->info("Import #{$import->id} (assessment #{$import->assessment_id}, status {$import->status->value}".($d['mapping_confirmed'] ? ', mapping confirmed' : '').')');
        $this->line(sprintf('%d codes: %d matched, %d suggested, %d new, %d not mapped.', $s['total'], $s['matched'], $s['suggested'], $s['new'], $s['unmapped']));

        $this->table(
            ['Code in the project', 'Quotations', 'Becomes', 'Status', 'Code', 'Default'],
            array_map(fn (array $c) => [$c['name'], $c['quotations'], $c['target'], $c['status'], $c['proposed_code'] ?? '', $c['default_action'] ?? ''], $d['codes']),
        );

        $this->newLine();
        $this->line('Why (amber and red rows):');
        foreach ($d['codes'] as $c) {
            if (in_array($c['status'], ['suggested', 'new', 'unmapped'], true)) {
                $this->line("  - {$c['name']}: ".($c['reason'] ?: 'Not proposed yet'));
            }
        }

        $u = $d['unused_actions'];
        $this->newLine();
        $this->line('Actions of the assessment that no code uses: '.count($u['removed_on_confirm']).' would be removed, '.count($u['kept_in_use']).' stay because they are in use.');
        foreach ($u['removed_on_confirm'] as $a) {
            $this->line("  - removed: {$a}");
        }
        foreach ($u['kept_in_use'] as $a) {
            $this->line("  - kept (in use): {$a}");
        }

        $this->newLine();
        $this->line('Document types: '.collect($d['document_types'])->map(fn ($n, $t) => "{$t} {$n}")->implode(', '));

        if ($plan->notices !== []) {
            $this->newLine();
            $this->line('Notices (do not block):');
            foreach ($d['notices'] as $n) {
                $this->line("  - {$n}");
            }
        }

        $this->newLine();
        if ($d['problems'] === []) {
            $this->info('Nothing blocks confirmation.');
        } else {
            $this->warn(count($d['problems']).(count($d['problems']) === 1 ? ' thing blocks' : ' things block').' confirmation:');
            foreach ($d['problems'] as $p) {
                $this->line("  - {$p}");
            }
        }
    }
}
