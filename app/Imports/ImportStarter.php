<?php

namespace App\Imports;

use App\Enums\ImportStatus;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates the import record of a project file (spec 6.1), for the artisan command and for the browser upload. The
 * assessment row is locked while this checks and creates, so two requests cannot both start an import.
 */
class ImportStarter
{
    /**
     * @param  string  $path  absolute path of the file on this server
     * @return Import|string the import, or the reason why none was created
     */
    public function start(Assessment $assessment, string $format, string $path, string $hash, ?User $user, ?string $originalName = null): Import|string
    {
        return DB::transaction(function () use ($assessment, $format, $path, $hash, $user, $originalName) {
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
                'original_filename' => $originalName ?? basename($path),
                'stored_path' => $path,
                'content_hash' => $hash,
            ]);
        });
    }
}
