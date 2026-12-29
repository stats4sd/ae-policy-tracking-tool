<?php

namespace App\Console\Commands;

use App\Imports\Build\ImportRollback;
use App\Models\Import;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use LogicException;

class ImportRollbackCommand extends Command
{
    protected $signature = 'import:rollback
        {import : Id of the import}
        {--user= : Id or email of the user who rolls it back (default: the user who started the import)}
        {--force : Do not ask for confirmation}';

    protected $description = 'Roll an import back: delete its extracts and documents, restore the priority actions, clear the staging rows';

    public function handle(ImportRollback $rollback): int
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
            $this->error('Give the user who rolls it back with --user=<id or email>.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Roll back import #{$import->id} of assessment #{$import->assessment_id}? Its extracts and documents are deleted and its staging data is cleared.")) {
            return self::SUCCESS;
        }

        try {
            $r = $rollback->rollback($import, $user);
        } catch (AuthorizationException|LogicException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Rolled back. {$r->extractsDeleted} extracts and {$r->documentsDeleted} documents deleted, {$r->actionsRestored} priority actions put back, {$r->actionsDeleted} created ones removed.");
        foreach ($r->documentsKept as $name) {
            $this->warn("Kept (has extracts added by people): {$name}");
        }
        foreach ($r->actionsKept as $name) {
            $this->warn("Kept: {$name}");
        }

        return self::SUCCESS;
    }
}
