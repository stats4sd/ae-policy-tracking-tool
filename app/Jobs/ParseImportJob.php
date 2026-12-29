<?php

namespace App\Jobs;

use App\Imports\ImportParseRunner;
use App\Models\Import;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Parses the project file of an import into the staging tables. Re-running is safe: the stage starts by clearing its own rows. */
class ParseImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public Import $import) {}

    public function handle(ImportParseRunner $runner): void
    {
        $runner->run($this->import);
    }

    /** A crash that the runner did not catch (a killed worker, a timeout) must not leave the import reading for ever. */
    public function failed(?\Throwable $exception): void
    {
        app(ImportParseRunner::class)->fail($this->import, 'The file could not be read: '.($exception?->getMessage() ?? 'the job stopped.').' Upload the file again.');
    }
}
