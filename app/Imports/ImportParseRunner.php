<?php

namespace App\Imports;

use App\Enums\ImportStatus;
use App\Imports\Data\ParsedProject;
use App\Imports\Exceptions\UnsupportedSourceException;
use App\Imports\Mapping\ImportAutoMapper;
use App\Models\Import;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * The parse stage of an import (spec 6.2): read the project file with the source adapter, write the staging rows
 * and the report, propose a mapping for the codes and document groups, and move the import to "awaiting mapping". Used by the queued job and by the artisan command.
 * Safe to run again after a failure or an interrupted run.
 */
class ImportParseRunner
{
    public function __construct(
        private readonly ProjectParserRegistry $registry,
        private readonly ImportStager $stager,
        private readonly ImportReportBuilder $reports,
        private readonly ImportAutoMapper $mapper,
    ) {}

    /**
     * Parse and report without touching the database (dry run).
     *
     * @return array{0: ParsedProject, 1: array<string, mixed>}
     *
     * @throws UnsupportedSourceException
     */
    public function preview(string $format, string $path): array
    {
        $project = $this->registry->get($format)->parse($path);

        return [$project, $this->reports->build($project)];
    }

    /**
     * A problem with the file is recorded on the import (status failed, readable message) and not thrown.
     * An unexpected error is recorded and thrown again so it reaches the logs.
     */
    public function run(Import $import): Import
    {
        if (! in_array($import->status, [ImportStatus::Uploaded, ImportStatus::Parsing, ImportStatus::Failed], true)) {
            throw new LogicException("An import that is {$import->status->value} cannot be parsed again.");
        }

        $import->update(['status' => ImportStatus::Parsing, 'parse_started_at' => now(), 'error' => null, 'failed_at' => null]);

        try {
            if (! is_file($import->stored_path) || ! is_readable($import->stored_path)) {
                throw UnsupportedSourceException::notAProject($import->source_format, 'the file cannot be found or read.');
            }
            if (! $import->content_hash) {
                $import->content_hash = hash_file('sha256', $import->stored_path);
            }

            $project = $this->registry->get($import->source_format)->parse($import->stored_path);
            $report = $this->reports->build($project);
            // Reading a large file takes minutes, and the import can be cancelled meanwhile. Then nothing is staged.
            $staged = DB::transaction(function () use ($import, $project, $report): bool {
                if (Import::whereKey($import->id)->lockForUpdate()->first()?->status !== ImportStatus::Parsing) {
                    return false;
                }

                $this->stager->stage($import, $project);
                $import->update([
                    'status' => ImportStatus::AwaitingMapping,
                    'source_project_id' => $project->sourceId,
                    'source_version' => $project->sourceVersion,
                    'content_hash' => $import->content_hash,
                    'report' => $report,
                    'parsed_at' => now(),
                ]);

                return true;
            });

            if ($staged) {
                $this->mapper->run($import);
            }
        } catch (UnsupportedSourceException $e) {
            $this->fail($import, $e->getMessage());
        } catch (Throwable $e) {
            $this->fail($import, 'Unexpected error while reading the file: '.$e->getMessage());

            throw $e;
        }

        return $import->refresh();
    }

    /** Records why the file could not be read. An import that was cancelled meanwhile stays cancelled. */
    public function fail(Import $import, string $message): void
    {
        Import::whereKey($import->id)
            ->whereIn('status', [ImportStatus::Uploaded->value, ImportStatus::Parsing->value])
            ->update(['status' => ImportStatus::Failed->value, 'error' => mb_substr($message, 0, 2000), 'failed_at' => now()]);
        $import->refresh();
    }
}
