<?php

namespace App\Console\Commands;

use App\Imports\Upload\ChunkedUploads;
use Illuminate\Console\Command;

class ImportPruneUploads extends Command
{
    protected $signature = 'import:prune-uploads';

    protected $description = 'Delete the pieces of browser uploads of project files that were never finished';

    public function handle(ChunkedUploads $uploads): int
    {
        $this->info($uploads->prune().' unfinished uploads deleted.');

        return self::SUCCESS;
    }
}
