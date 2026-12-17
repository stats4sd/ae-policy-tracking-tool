<?php

namespace App\Imports\Build;

use App\Enums\ImportQuotationStatus;
use App\Enums\ImportStatus;
use App\Jobs\BuildImportDocumentJob;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\ImportDocument;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Starts and finishes the build stage of an import (spec 6.4): one job for each document to import, and the status
 * moves on when the last of them is done.
 */
class ImportBuilder
{
    /**
     * @param  bool  $sync  run the jobs now, in this process (for the command and for tests)
     *
     * @throws AuthorizationException when the user is not an admin of the assessment or a platform admin
     * @throws LogicException when the mapping is not confirmed, or the import is not waiting to be built
     */
    public function start(Import $import, User $by, bool $sync = false): int
    {
        $documents = DB::transaction(function () use ($import, $by) {
            $assessment = Assessment::whereKey($import->assessment_id)->lockForUpdate()->firstOrFail();
            $import = Import::whereKey($import->id)->lockForUpdate()->firstOrFail();

            if (! $by->isAssessmentAdmin($assessment)) {
                throw new AuthorizationException('Only the assessment\'s admins and platform admins can start a build.');
            }
            if ($import->status !== ImportStatus::AwaitingMapping || ! $import->isMappingConfirmed()) {
                throw new LogicException('The build needs an import whose mapping is confirmed and that has not been built ('.$import->status->value.').');
            }

            if (! is_file($import->stored_path) || ! is_readable($import->stored_path)) {
                throw new LogicException('The project file is no longer on the server, so the build cannot read the documents in it. Roll this import back and upload the file again.');
            }

            $documents = $import->documents()->where('include', true)->whereNull('unsupported_reason')->orderBy('id')->get();
            $import->documents()->whereKey($documents->modelKeys())->update(['build_status' => 'pending', 'build_error' => null]);

            // Quotations of documents that are not imported (left out, a duplicate, or without a readable PDF) have nothing to become.
            $import->quotations()->whereNotIn('import_document_id', $documents->modelKeys())
                ->where('status', ImportQuotationStatus::Pending->value)
                ->update(['status' => ImportQuotationStatus::Skipped->value, 'flags' => json_encode(['document_not_imported'])]);
            $import->update(['status' => ImportStatus::Building, 'build_started_at' => now(), 'error' => null]);

            return $documents;
        });

        $this->dispatch($documents, $sync);
        if ($documents->isEmpty()) {
            $this->documentFinished($import->id);
        }

        return $documents->count();
    }

    /**
     * Builds the documents that failed again.
     *
     * @throws AuthorizationException
     * @throws LogicException when no document failed, or the import is not waiting for review
     */
    public function retryFailed(Import $import, User $by, bool $sync = false): int
    {
        $documents = DB::transaction(function () use ($import, $by) {
            $assessment = Assessment::whereKey($import->assessment_id)->lockForUpdate()->firstOrFail();
            $import = Import::whereKey($import->id)->lockForUpdate()->firstOrFail();

            if (! $by->isAssessmentAdmin($assessment)) {
                throw new AuthorizationException('Only the assessment\'s admins and platform admins can retry a build.');
            }
            $failed = $import->documents()->where('build_status', 'failed')->orderBy('id')->get();
            if ($import->status !== ImportStatus::AwaitingReview || $failed->isEmpty()) {
                throw new LogicException('There is nothing to retry: no document failed, or the import is not waiting for review.');
            }

            $import->documents()->whereKey($failed->modelKeys())->update(['build_status' => 'pending', 'build_error' => null]);
            $import->update(['status' => ImportStatus::Building, 'built_at' => null]);

            return $failed;
        });

        $this->dispatch($documents, $sync);

        return $documents->count();
    }

    /** Called after each document. When none is waiting or running any more, the import moves on to review. */
    public function documentFinished(int $importId): void
    {
        DB::transaction(function () use ($importId): void {
            $import = Import::whereKey($importId)->lockForUpdate()->first();
            if ($import === null || $import->status !== ImportStatus::Building) {
                return;
            }
            if ($import->documents()->whereIn('build_status', ['pending', 'building'])->exists()) {
                return;
            }

            $import->update(['status' => ImportStatus::AwaitingReview, 'built_at' => now()]);
        });
    }

    /** @param Collection<int, ImportDocument> $documents */
    private function dispatch($documents, bool $sync): void
    {
        foreach ($documents as $document) {
            $sync ? BuildImportDocumentJob::dispatchSync($document) : BuildImportDocumentJob::dispatch($document);
        }
    }
}
