<?php

namespace App\Console\Commands;

use App\Imports\Build\ImportBuilder;
use App\Models\Import;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use LogicException;

class ImportBuild extends Command
{
    protected $signature = 'import:build
        {import : Id of the import}
        {--user= : Id or email of the user who starts the build (default: the user who started the import)}
        {--retry : Build the documents that failed again instead of starting the build}
        {--sync : Run in this process and wait, instead of on the queue}';

    protected $description = 'Build the documents and extracts of an import whose mapping is confirmed';

    public function handle(ImportBuilder $builder): int
    {
        $import = Import::find((int) $this->argument('import'));
        if ($import === null) {
            $this->error('Import "'.$this->argument('import').'" does not exist.');

            return self::FAILURE;
        }

        $needle = $this->option('user');
        $user = $needle !== null
            ? (ctype_digit((string) $needle) ? User::find((int) $needle) : User::where('email', $needle)->first())
            : User::find($import->user_id);
        if ($user === null) {
            $this->error('Give the user who starts the build with --user=<id or email>.');

            return self::FAILURE;
        }

        try {
            $count = $this->option('retry')
                ? $builder->retryFailed($import, $user, (bool) $this->option('sync'))
                : $builder->start($import, $user, (bool) $this->option('sync'));
        } catch (AuthorizationException|LogicException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $import->refresh();
        $this->info($this->option('sync')
            ? "Built {$count} documents. The import is now {$import->status->value}."
            : "{$count} documents are queued. Make sure a queue worker is running (php artisan queue:work).");

        $failed = $import->documents()->where('build_status', 'failed')->get();
        foreach ($failed as $document) {
            $this->warn("Failed: {$document->name}: {$document->build_error}");
        }

        return $failed->isEmpty() ? self::SUCCESS : self::FAILURE;
    }
}
