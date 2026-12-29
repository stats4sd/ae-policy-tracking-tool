<?php

namespace App\Jobs;

use App\Models\PolicyDocument;
use App\Models\PolicyDocumentPage;
use App\Support\PdfPageExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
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
        return PdfPageExtractor::run($filePath);
    }

    /** @return array<int, array<string, mixed>>|null */
    private function parsePages(string $output): ?array
    {
        return PdfPageExtractor::parsePages($output);
    }
}
