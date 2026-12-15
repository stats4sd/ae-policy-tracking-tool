<?php

namespace App\Console\Commands;

use App\Enums\ImportStatus;
use App\Imports\Exceptions\UnsupportedSourceException;
use App\Imports\ImportParseRunner;
use App\Imports\Mapping\ImportAutoMapper;
use App\Imports\ProjectParserRegistry;
use App\Jobs\ParseImportJob;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Starts an import of a source project file (spec 6.1) and runs its parse stage: the file is read, the staging
 * tables are filled and a report is printed. Nothing is written to policy documents or extracts.
 */
class ImportRun extends Command
{
    protected $signature = 'import:run
        {format : Source format, for example atlasti}
        {path : Path to the project file on this server}
        {assessment : Id of the assessment to import into}
        {--user= : Id or email of the user who starts the import}
        {--dry-run : Read the file and print the report without writing anything to the database}
        {--json : Print the result as JSON}
        {--queue : Parse on the queue instead of now}';

    protected $description = 'Import a project file from another analysis tool into an assessment (parse stage)';

    public function handle(ProjectParserRegistry $registry, ImportParseRunner $runner): int
    {
        $format = (string) $this->argument('format');
        $path = (string) $this->argument('path');
        $json = (bool) $this->option('json');

        if (! in_array($format, $registry->formats(), true)) {
            return $this->stop(UnsupportedSourceException::unknownFormat($format, $registry->formats())->getMessage());
        }
        $real = is_file($path) && is_readable($path) ? realpath($path) : false;
        if ($real === false) {
            return $this->stop("The file \"{$path}\" cannot be found or read.");
        }
        $assessmentId = (string) $this->argument('assessment');
        $assessment = ctype_digit($assessmentId) ? Assessment::find((int) $assessmentId) : null;
        if ($assessment === null) {
            return $this->stop("Assessment \"{$assessmentId}\" does not exist. Give its numeric id.");
        }
        $user = null;
        if ($this->option('user') !== null) {
            $needle = (string) $this->option('user');
            $user = ctype_digit($needle) ? User::find((int) $needle) : User::where('email', $needle)->first();
            if ($user === null) {
                return $this->stop("User \"{$needle}\" does not exist.");
            }
        }

        if ($this->option('dry-run')) {
            try {
                [, $report] = $runner->preview($format, $real);
            } catch (UnsupportedSourceException $e) {
                return $this->stop($e->getMessage());
            }
            $this->output($json, ['dry_run' => true, 'report' => $report], $report);

            return self::SUCCESS;
        }

        $hash = hash_file('sha256', $real);

        // The assessment row is locked while we check and create, so two commands cannot both start an import.
        $import = DB::transaction(function () use ($assessment, $format, $real, $hash, $user) {
            Assessment::whereKey($assessment->id)->lockForUpdate()->first();

            $active = Import::where('assessment_id', $assessment->id)->active()->first();
            if ($active !== null) {
                return "This assessment already has an import in progress (#{$active->id}, {$active->status->value}). Finish or roll it back first.";
            }
            $done = Import::where('assessment_id', $assessment->id)->where('status', ImportStatus::Completed)->where('content_hash', $hash)->first();
            if ($done !== null) {
                return "This exact file was already imported into this assessment (#{$done->id}).";
            }

            return Import::create([
                'assessment_id' => $assessment->id,
                'user_id' => $user?->id,
                'status' => ImportStatus::Uploaded,
                'source_format' => $format,
                'original_filename' => basename($real),
                'stored_path' => $real,
                'content_hash' => $hash,
            ]);
        });
        if (is_string($import)) {
            return $this->stop($import);
        }

        if ($this->option('queue')) {
            ParseImportJob::dispatch($import);
            $this->output($json, ['import_id' => $import->id, 'status' => $import->status->value, 'queued' => true], null, "Import #{$import->id} is queued. Check its status in the imports table.");

            return self::SUCCESS;
        }

        $import = $runner->run($import);

        if ($import->status === ImportStatus::Failed) {
            if ($json) {
                $this->line(json_encode(['import_id' => $import->id, 'status' => 'failed', 'error' => $import->error], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            } else {
                $this->error("Import #{$import->id} failed: {$import->error}");
            }

            return self::FAILURE;
        }

        $mapping = app(ImportAutoMapper::class)->summary($import);
        $this->output($json, ['import_id' => $import->id, 'status' => $import->status->value, 'mapping' => $mapping, 'report' => $import->report], $import->report, "Import #{$import->id} is ready for mapping (status: {$import->status->value}).");
        if (! $json) {
            $this->line(sprintf('Proposed mapping: %d matched, %d suggested, %d new, %d not mapped. Show it with: php artisan import:map %d', $mapping['matched'], $mapping['suggested'], $mapping['new'], $mapping['unmapped'], $import->id));
        }

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>|null  $report */
    private function output(bool $json, array $data, ?array $report, ?string $headline = null): void
    {
        if ($json) {
            $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return;
        }
        if ($headline !== null) {
            $this->info($headline);
        } elseif (! empty($data['dry_run'])) {
            $this->info('Dry run: nothing was written to the database.');
        }
        if ($report !== null) {
            $this->printReport($report);
        }
    }

    /** @param  array<string, mixed>  $r */
    private function printReport(array $r): void
    {
        $d = $r['documents'];
        $q = $r['quotations'];

        $this->newLine();
        $this->line("Project: {$r['source']['project_name']} ({$r['source']['format']}, version {$r['source']['version']})");
        $this->table(['', 'Count'], [
            ['Documents', "{$d['total']} ({$d['distinct_files']} distinct files, {$d['supported']} readable)"],
            ['Pages (counted per document / stored)', "{$d['pages_counted_per_document']} / {$d['pages_stored']}"],
            ['Quotations in the source', $q['in_source']],
            ['  coded', $q['coded']],
            ['  uncoded (not imported)', $q['uncoded']],
            ['  staged', $q['staged']],
            ['  coded but unsupported', $q['unsupported_count']],
            ['  spanning pages / three or more', "{$q['cross_page']} / {$q['three_or_more_pages']}"],
            ['  with a comment', $q['with_comment']],
            ['Codes', "{$r['codes']['total']} (".implode(', ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($r['codes']['by_kind']), $r['codes']['by_kind'])).')'],
            ['Codings', $r['codings']],
        ]);

        if ($d['groups'] !== []) {
            $this->line('Document groups: '.implode(', ', array_map(fn ($k, $v) => "{$k} ({$v})", array_keys($d['groups']), $d['groups'])));
        }
        foreach ($d['duplicates'] as $x) {
            $this->line("Duplicate document: {$x['name']} is the same file as {$x['duplicate_of']}");
        }
        foreach ($d['without_text_layer'] as $n) {
            $this->line("No text layer: {$n}");
        }
        foreach ($d['unsupported'] as $x) {
            $this->warn("Document not supported: {$x['name']}: {$x['reason']}");
        }
        foreach (array_slice($q['unsupported'], 0, 10) as $x) {
            $this->warn("Quotation {$x['ref']} not supported: {$x['reason']}");
        }
        if ($q['unsupported_count'] > 10) {
            $this->warn(($q['unsupported_count'] - 10).' more unsupported quotations: see the report on the import.');
        }
        foreach ($r['codes']['unused'] as $n) {
            $this->line("Code without quotations: {$n}");
        }
        foreach ($r['ignored'] as $what => $n) {
            $this->line("Ignored: {$what} ({$n})");
        }
        foreach ($r['warnings'] as $w) {
            $this->warn($w);
        }
    }

    private function stop(string $message): int
    {
        if ($this->option('json')) {
            $this->line(json_encode(['error' => $message], JSON_UNESCAPED_UNICODE));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
