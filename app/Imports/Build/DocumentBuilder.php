<?php

namespace App\Imports\Build;

use App\Enums\ImportStatus;
use App\Imports\Data\ParsedDocument;
use App\Imports\ProjectParserRegistry;
use App\Models\Import;
use App\Models\ImportDocument;
use App\Models\PolicyDocument;
use App\Models\PolicyDocumentPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Builds one document of an import (spec 6.4): the policy document with its PDF, the page content, and the extracts of
 * its quotations. A failure is kept on the document and does not stop the rest of the import. Safe to run again: every
 * step looks at what already exists.
 */
class DocumentBuilder
{
    public function __construct(
        private readonly ProjectParserRegistry $registry,
        private readonly QuotationExtractBuilder $quotations,
        private readonly PageContentReader $reader,
    ) {}

    public function build(ImportDocument $document): void
    {
        $import = Import::findOrFail($document->import_id);
        if ($import->status !== ImportStatus::Building) {
            return; // rolled back or finished while this job waited in the queue
        }

        $document->update(['build_status' => 'building', 'build_error' => null]);

        try {
            $policyDocument = $this->policyDocument($import, $document);
            if ($this->cancelled($import)) {
                $this->discard($policyDocument, $import);

                return;
            }
            $this->pages($policyDocument);
            // Reading a PDF takes long enough for the import to be rolled back meanwhile. Then nothing may be left behind.
            if ($this->cancelled($import)) {
                $this->discard($policyDocument, $import);

                return;
            }
            $this->quotations->buildAll($document, $policyDocument);
            $document->update(['build_status' => 'built']);
        } catch (Throwable $e) {
            report($e);
            $document->update(['build_status' => 'failed', 'build_error' => Str::limit($e->getMessage(), 2000, '...')]);
        }
    }

    /** Whether the import was rolled back (or is no longer building) while this document was being built. */
    private function cancelled(Import $import): bool
    {
        return Import::find($import->id)?->status !== ImportStatus::Building;
    }

    /** Removes what a job created after its import was rolled back. */
    private function discard(PolicyDocument $policyDocument, Import $import): void
    {
        if ($policyDocument->import_id === $import->id && ! $policyDocument->extracts()->withTrashed()->exists()) {
            $policyDocument->pages()->delete();
            $policyDocument->delete();
        }
    }

    private function policyDocument(Import $import, ImportDocument $document): PolicyDocument
    {
        $existing = $document->policy_document_id !== null ? PolicyDocument::find($document->policy_document_id) : null;
        if ($existing !== null && $existing->getFirstMedia('policy-documents') !== null) {
            return $existing;
        }

        $import->loadMissing('assessment');
        $name = trim($document->name);

        $policyDocument = $existing ?? PolicyDocument::create([
            'assessment_id' => $import->assessment_id,
            'import_id' => $import->id,
            'name' => Str::limit($name, 400, ''),
            'short_title' => Str::limit($this->shortTitle($name), 200, ''),
            'year' => preg_match('/_(\d{4})$/', $name, $m) === 1 ? (int) $m[1] : null,
            'language_id' => $import->assessment->language_id,
            'document_type_id' => $document->document_type_id,
        ]);
        $document->update(['policy_document_id' => $policyDocument->id]);

        $parsed = new ParsedDocument($document->source_ref, $document->source_guid, $document->name, $document->group_names ?? [], (int) $document->page_count, (string) $document->content_hash);
        $stream = $this->registry->get($import->source_format)->openDocument($import->stored_path, $parsed);
        try {
            // The upload listener ignores documents that belong to an import, so nothing starts on its own.
            $policyDocument->addMediaFromStream($stream)
                ->usingFileName(Str::slug(Str::limit($this->shortTitle($name), 80, '')) ?: 'document')
                ->toMediaCollection('policy-documents');
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $policyDocument;
    }

    /** "KEN_Coffee Act Chapter 333_2012" becomes "Coffee Act Chapter 333". */
    private function shortTitle(string $name): string
    {
        $title = preg_replace('/^[A-Z]{2,4}_/', '', $name) ?? $name;

        return trim(preg_replace('/_\d{4}$/', '', $title) ?? $title);
    }

    /** Reads the PDF with the platform's own extraction, unless the document already has its pages. */
    private function pages(PolicyDocument $policyDocument): void
    {
        if ($policyDocument->pages()->exists()) {
            return;
        }

        $media = $policyDocument->getFirstMedia('policy-documents') ?? throw new RuntimeException('The document has no PDF.');
        $pages = $this->reader->read($media->getPath());

        DB::transaction(function () use ($policyDocument, $pages): void {
            foreach ($pages as $page) {
                PolicyDocumentPage::create([
                    'policy_document_id' => $policyDocument->id,
                    'page_number' => $page['page'],
                    'content' => $page['text'],
                    'page_type' => $page['page_type'],
                ]);
            }
        });
    }
}
