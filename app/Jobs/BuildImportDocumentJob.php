<?php

namespace App\Jobs;

use App\Imports\Build\DocumentBuilder;
use App\Imports\Build\ImportBuilder;
use App\Models\ImportDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Builds one document of an import. A failure is recorded on the document, so the import goes on with the others. */
class BuildImportDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** Reading a long or scanned PDF takes minutes. */
    public int $timeout = 3600;

    public function __construct(public ImportDocument $document) {}

    public function handle(DocumentBuilder $builder, ImportBuilder $imports): void
    {
        $builder->build($this->document);
        $imports->documentFinished($this->document->import_id);
    }

    /** A crash that the builder did not catch (a killed worker, a timeout) still has to release the import. */
    public function failed(?\Throwable $exception): void
    {
        $this->document->refresh();
        if (in_array($this->document->build_status, ['pending', 'building'], true)) {
            $this->document->update(['build_status' => 'failed', 'build_error' => $exception?->getMessage() ?? 'The job stopped.']);
        }
        app(ImportBuilder::class)->documentFinished($this->document->import_id);
    }
}
