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
}
