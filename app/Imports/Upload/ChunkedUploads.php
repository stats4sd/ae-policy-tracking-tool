<?php

namespace App\Imports\Upload;

use App\Imports\ImportStarter;
use App\Jobs\ParseImportJob;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Receives a project file in pieces (spec 6.1) and, when the last piece is in, puts it together, checks it and starts
 * the import. Every upload has a folder with its meta data and one file per piece. Only the person who began an upload
 * can add to it, and only an admin of the assessment can begin one.
 */
class ChunkedUploads
{
    public function __construct(private readonly ImportStarter $starter) {}

    /**
     * @return array{id: string, chunk_size: int, chunks: int}
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException with a message for the person
     */
    public function begin(User $by, Assessment $assessment, string $format, string $filename, int $size): array
    {
        $this->authorize($by, $assessment);

        $extension = config("imports.upload.formats.{$format}");
        if ($extension === null) {
            throw new InvalidArgumentException('This file type is not supported.');
        }
        if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== $extension) {
            throw new InvalidArgumentException("The file must be a .{$extension} file.");
        }
        if ($size < 1) {
            throw new InvalidArgumentException('The file is empty.');
        }
        if ($size > (int) config('imports.upload.max_size')) {
            throw new InvalidArgumentException('The file is too large (the limit is '.round((int) config('imports.upload.max_size') / 1_000_000).' MB).');
        }
        // Better to say so before a 400 MB file is sent than after.
        $active = Import::where('assessment_id', $assessment->id)->active()->first();
        if ($active !== null) {
            throw new InvalidArgumentException("This assessment already has an import in progress (#{$active->id}). Finish or roll it back first.");
        }

        $chunkSize = (int) config('imports.upload.chunk_size');
        $id = (string) Str::uuid();
        File::ensureDirectoryExists($this->dir($id));
        File::put($this->dir($id).'/meta.json', json_encode([
            'user_id' => $by->id,
            'assessment_id' => $assessment->id,
            'format' => $format,
            'filename' => mb_substr(basename(str_replace('\\', '/', $filename)), 0, 250),
            'size' => $size,
            'chunk_size' => $chunkSize,
        ], JSON_THROW_ON_ERROR));

        return ['id' => $id, 'chunk_size' => $chunkSize, 'chunks' => (int) ceil($size / $chunkSize)];
    }

    /**
     * Stores one piece. Sending a piece again replaces it, so a failed request can be repeated.
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function chunk(User $by, string $id, int $index, string $content): void
    {
        $meta = $this->meta($by, $id);
        $chunks = (int) ceil($meta['size'] / $meta['chunk_size']);
        if ($index < 0 || $index >= $chunks) {
            throw new InvalidArgumentException('This piece does not belong to the file.');
        }
        $expected = $index === $chunks - 1 ? $meta['size'] - $meta['chunk_size'] * ($chunks - 1) : $meta['chunk_size'];
        if (strlen($content) !== $expected) {
            throw new InvalidArgumentException("Piece {$index} has the wrong size (got ".strlen($content).", expected {$expected}).");
        }

        File::put($this->dir($id).'/'.$index.'.part', $content);
    }

    /**
     * Puts the pieces together, checks the file and creates the import, which is parsed on the queue.
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException with a message for the person
     */
    public function finish(User $by, string $id): Import
    {
        $meta = $this->meta($by, $id);
        $assessment = Assessment::findOrFail($meta['assessment_id']);
        $this->authorize($by, $assessment);

        $chunks = (int) ceil($meta['size'] / $meta['chunk_size']);
        for ($i = 0; $i < $chunks; $i++) {
            if (! is_file($this->dir($id)."/{$i}.part")) {
                throw new InvalidArgumentException("Piece {$i} is missing. Upload the file again.");
            }
        }

        $directory = $this->root().'/imports/'.$assessment->id;
        File::ensureDirectoryExists($directory);
        $target = $directory.'/'.Str::uuid().'.'.config("imports.upload.formats.{$meta['format']}");

        $out = fopen($target, 'wb');
        if ($out === false) {
            throw new RuntimeException('The file cannot be saved.');
        }
        try {
            for ($i = 0; $i < $chunks; $i++) {
                $in = fopen($this->dir($id)."/{$i}.part", 'rb');
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
        } finally {
            fclose($out);
        }

        if (filesize($target) !== $meta['size'] || file_get_contents($target, false, null, 0, 2) !== 'PK') {
            File::delete($target);
            throw new InvalidArgumentException('The file is not a complete project file (it should be a zip archive). Upload it again.');
        }

        $import = $this->starter->start($assessment, $meta['format'], $target, hash_file('sha256', $target), $by, $meta['filename']);
        if (is_string($import)) {
            File::delete($target);
            $this->abort($by, $id);
            throw new InvalidArgumentException($import);
        }

        $this->abort($by, $id);
        ParseImportJob::dispatch($import);

        return $import;
    }

    /** Deletes what was received of an upload. */
    public function abort(User $by, string $id): void
    {
        $this->meta($by, $id);
        File::deleteDirectory($this->dir($id));
    }

    /**
     * Deletes the uploads that were never finished.
     *
     * @return int how many were deleted
     */
    public function prune(): int
    {
        $count = 0;
        $limit = now()->subHours((int) config('imports.upload.stale_after_hours'))->getTimestamp();
        File::ensureDirectoryExists($this->root().'/import-uploads');
        foreach (File::directories($this->root().'/import-uploads') as $directory) {
            if (File::lastModified($directory) < $limit) {
                File::deleteDirectory($directory);
                $count++;
            }
        }

        return $count;
    }

    private function root(): string
    {
        return rtrim((string) config('imports.upload.storage_path'), '/');
    }

    private function dir(string $id): string
    {
        return $this->root().'/import-uploads/'.$id;
    }

    /**
     * @return array{user_id: int, assessment_id: int, format: string, filename: string, size: int, chunk_size: int}
     */
    private function meta(User $by, string $id): array
    {
        if (! Str::isUuid($id) || ! is_file($this->dir($id).'/meta.json')) {
            throw new InvalidArgumentException('This upload does not exist or has expired. Start again.');
        }
        $meta = json_decode((string) file_get_contents($this->dir($id).'/meta.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($meta['user_id'] !== $by->id) {
            throw new AuthorizationException('This upload belongs to someone else.');
        }

        return $meta;
    }

    private function authorize(User $by, Assessment $assessment): void
    {
        if (! $by->isAssessmentAdmin($assessment)) {
            throw new AuthorizationException('Only the assessment\'s admins and platform admins can upload a project file.');
        }
    }
}
