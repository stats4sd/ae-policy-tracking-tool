<?php

namespace App\Jobs;

use App\Models\PolicyDocument;
use App\Models\PolicyDocumentPage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class PolicyDocumentExtractContent implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public readonly PolicyDocument $policyDocument)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $media = $this->policyDocument->getFirstMedia('policy-documents');
        if (! $media) {
            $this->fail(new RuntimeException("Policy document {$this->policyDocument->id} has no uploaded file."));

            return;
        }

        $output = $this->extractPagesFromPdfWithPython($media->getPath());
        $pages = $this->parsePages($output);

        if ($pages === null) {
            // Stops the job chain (so the automatic search does not run on a document with no pages)
            // and calls failed(), which resets the processing flag.
            $this->fail(new RuntimeException(
                'Could not read page content from the extraction output. Output started with: '
                .Str::limit(trim($output), 300)
            ));

            return;
        }

        // Remove existing pages for re-extraction support. In a transaction so a failure part-way
        // through does not leave the document with no pages.
        DB::transaction(function () use ($pages) {
            $this->policyDocument->pages()->delete();

            foreach ($pages as $page) {
                PolicyDocumentPage::create([
                    'policy_document_id' => $this->policyDocument->id,
                    'page_number' => $page['page'],
                    'content' => $page['text'],
                    'page_type' => $page['page_type'] ?? 'unknown',
                ]);
            }
        });
    }

    /**
     * Called when the job fails or throws. Without this the document would stay in the
     * "processing" state for ever, because the rest of the chain never runs.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Policy document content extraction failed', [
            'policy_document_id' => $this->policyDocument->id,
            'error' => $exception?->getMessage(),
        ]);

        try {
            $this->policyDocument->stopProcessing();
        } catch (Throwable $e) {
            // The flag is reset before the broadcast is sent, so a broadcast failure can be ignored.
            Log::warning('Could not broadcast that processing stopped', [
                'policy_document_id' => $this->policyDocument->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function extractPagesFromPdfWithPython(string $filePath): string
    {
        // An absolute path and an argument array: no dependence on the working directory, and no shell,
        // so a file name cannot be interpreted as a command.
        $process = new Process([
            base_path('venv/bin/python3'),
            base_path('scripts/extract_with_pymupdf.py'),
            '--pages',
            $filePath,
        ], base_path());

        // Large or scanned documents can take a long time. The queue worker's own timeout applies.
        $process->setTimeout(null);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                'Page extraction exited with code '.$process->getExitCode().': '
                .Str::limit(trim($process->getErrorOutput()), 500)
            );
        }

        $output = $this->removePicturePlaceholders($process->getOutput());

        return $this->removeExtractedPictureText($output);
    }

    /**
     * The script prints its result as a single line of JSON. Libraries it uses can print warnings
     * to the same stream first (for example when Tesseract language data is missing), so look
     * for the JSON line instead of decoding the whole output.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function parsePages(string $output): ?array
    {
        // Split on plain line breaks only. `\R` also matches the byte 0x85, which can occur inside a
        // multi-byte UTF-8 character and would cut the JSON line in half.
        foreach (array_reverse(preg_split('/\r\n|\n|\r/', $output) ?: []) as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] !== '[') {
                continue;
            }

            $pages = json_decode($line, true);

            if (is_array($pages)) {
                return $pages;
            }
        }

        return null;
    }

    private function removePicturePlaceholders(string $text): string
    {
        return preg_replace('/==> picture \[\d+ x \d+\] intentionally omitted <==/m', '', $text);
    }

    private function removeExtractedPictureText(string $text): string
    {
        return preg_replace('/----- Start of picture text -----.*?----- End of picture text -----/s', '', $text) ?? $text;
    }
}
