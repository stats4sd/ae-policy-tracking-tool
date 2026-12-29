<?php

use App\Jobs\BuildImportDocumentJob;
use App\Jobs\ParseImportJob;
use App\Models\Import;
use App\Models\ImportDocument;

it('does not hand a running import job to a second worker', function (string $connection) {
    $retryAfter = config("queue.connections.{$connection}.retry_after");

    expect($retryAfter)->toBeGreaterThan((new BuildImportDocumentJob(new ImportDocument))->timeout)
        ->toBeGreaterThan((new ParseImportJob(new Import))->timeout);
})->with(['database', 'redis', 'beanstalkd']);
