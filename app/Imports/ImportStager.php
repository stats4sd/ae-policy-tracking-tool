<?php

namespace App\Imports;

use App\Imports\Data\ParsedProject;
use App\Models\Import;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Writes a parsed project into the staging tables of an import (spec 9). Safe to run again for the same import:
 * it first removes that import's staging rows, all in one transaction, so a failure leaves the previous state and
 * a retry never duplicates rows. Writes nothing outside the staging tables.
 */
class ImportStager
{
    private const MAX_ROWS = 500;

    private const MAX_BYTES = 1_000_000;

    public function stage(Import $import, ParsedProject $project): void
    {
        DB::transaction(function () use ($import, $project) {
            $this->wipe($import);
            $docIds = $this->documents($import, $project);
            $this->pages($project, $docIds);
            $merger = DuplicateQuotationMerger::for($project);
            $codeIds = $this->codes($import, $project, $merger);
            $quotationIds = $this->quotations($import, $project, $docIds, $merger);
            $this->codings($project, $codeIds, $quotationIds, $merger);
        });
    }

    private function wipe(Import $import): void
    {
        // Quotations first (removes their codings), then codes, then documents (removes their pages).
        $import->quotations()->delete();
        $import->codes()->delete();
        $import->documents()->delete();
    }

    /** @return array<string, int> source ref => import_documents.id */
    private function documents(Import $import, ParsedProject $p): array
    {
        $dups = DocumentDeduplicator::duplicates($p->documents);
        $now = now();
        $rows = [];
        foreach ($p->documents as $d) {
            $rows[] = [
                'import_id' => $import->id,
                'source_ref' => $d->sourceRef,
                'source_guid' => $d->sourceGuid,
                'name' => $d->name,
                'content_hash' => $d->contentHash === '' ? null : $d->contentHash,
                'group_names' => $this->json($d->groups),
                'page_count' => $d->pageCount,
                // A document that cannot be read, or that repeats another, is not built on its own.
                'include' => $d->isSupported() && ! isset($dups[$d->sourceRef]),
                'unsupported_reason' => $d->unsupportedReason,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $this->insert('import_documents', $rows);

        $ids = DB::table('import_documents')->where('import_id', $import->id)->pluck('id', 'source_ref')->all();

        foreach ($dups as $ref => $of) {
            DB::table('import_documents')->where('id', $ids[$ref])->update(['duplicate_of_id' => $ids[$of]]);
        }

        return $ids;
    }

    /** @param  array<string, int>  $docIds */
    private function pages(ParsedProject $p, array $docIds): void
    {
        $dups = DocumentDeduplicator::duplicates($p->documents);
        $rows = (function () use ($p, $docIds, $dups) {
            foreach ($p->documents as $d) {
                if ($d->pages === null || isset($dups[$d->sourceRef])) {
                    continue; // no page text, or the same file as an earlier document
                }
                foreach ($d->pages as $number => $text) {
                    yield ['import_document_id' => $docIds[$d->sourceRef], 'page_number' => $number, 'source_text' => $text];
                }
            }
        })();
        $this->insert('import_document_pages', $rows);
    }

    /** @return array<string, int> source id => import_codes.id */
    private function codes(Import $import, ParsedProject $p, DuplicateQuotationMerger $merger): array
    {
        $count = [];
        foreach ($this->mergedCodings($p, $merger) as [$codeId]) {
            $count[$codeId] = ($count[$codeId] ?? 0) + 1;
        }
        $now = now();
        $rows = [];
        foreach ($p->codes as $c) {
            $rows[] = [
                'import_id' => $import->id,
                'source_guid' => $c->sourceId,
                'name' => $c->name,
                'group_names' => $this->json($c->groups),
                'description' => $c->description,
                'quotation_count' => $count[$c->sourceId] ?? 0,
                'target_type' => 'unmapped',
                'match_status' => 'unmapped',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $this->insert('import_codes', $rows);

        return DB::table('import_codes')->where('import_id', $import->id)->pluck('id', 'source_guid')->all();
    }

    /**
     * @param  array<string, int>  $docIds
     * @return array<string, int> source id => import_quotations.id
     */
    private function quotations(Import $import, ParsedProject $p, array $docIds, DuplicateQuotationMerger $merger): array
    {
        $now = now();
        $rows = (function () use ($import, $p, $docIds, $merger, $now) {
            foreach ($p->quotations as $q) {
                if (! $merger->isStaged($q->sourceGuid)) {
                    continue; // repeats a quotation of the kept document, which takes its codes
                }
                yield [
                    'import_id' => $import->id,
                    // A quotation of a duplicate document is staged on the document that is kept.
                    'import_document_id' => $docIds[$merger->documentRefs[$q->sourceGuid]],
                    'source_ref' => $q->sourceRef,
                    'source_guid' => $q->sourceGuid,
                    'start_page' => $q->startPage,
                    'end_page' => $q->endPage,
                    'start_index' => $q->startIndex,
                    'end_index' => $q->endIndex,
                    'source_position' => $this->json($q->sourcePosition),
                    'text' => $q->text,
                    'comment' => $q->comment,
                    'source_author' => $q->author,
                    'source_created_at' => $this->date($q->createdAt),
                    'source_modified_at' => $this->date($q->modifiedAt),
                    'status' => 'pending',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        })();
        $this->insert('import_quotations', $rows);

        return DB::table('import_quotations')->where('import_id', $import->id)->pluck('id', 'source_guid')->all();
    }

    /**
     * @param  array<string, int>  $codeIds
     * @param  array<string, int>  $quotationIds
     */
    private function codings(ParsedProject $p, array $codeIds, array $quotationIds, DuplicateQuotationMerger $merger): void
    {
        $rows = (function () use ($p, $codeIds, $quotationIds, $merger) {
            foreach ($this->mergedCodings($p, $merger) as [$codeId, $quotationId]) {
                yield ['import_code_id' => $codeIds[$codeId], 'import_quotation_id' => $quotationIds[$quotationId]];
            }
        })();
        $this->insert('import_code_quotation', $rows);
    }

    /**
     * The codings as they are staged: a coding of a repeated quotation becomes one of the quotation that is kept, once.
     *
     * @return list<array{0: string, 1: string}> code id and quotation id, as in the source
     */
    private function mergedCodings(ParsedProject $p, DuplicateQuotationMerger $merger): array
    {
        $pairs = [];
        foreach ($p->codings as $c) {
            $quotationId = $merger->survivors[$c->quotationId];
            $pairs[$c->codeId."\0".$quotationId] = [$c->codeId, $quotationId];
        }

        return array_values($pairs);
    }

    /** Insert in batches limited by row count and size, so no statement gets near the server's packet limit. @param iterable<array<string, mixed>> $rows */
    private function insert(string $table, iterable $rows): void
    {
        $batch = [];
        $bytes = 0;
        foreach ($rows as $row) {
            $size = 0;
            foreach ($row as $v) {
                $size += is_string($v) ? strlen($v) : 8;
            }
            if ($batch !== [] && (count($batch) >= self::MAX_ROWS || $bytes + $size > self::MAX_BYTES)) {
                DB::table($table)->insert($batch);
                $batch = [];
                $bytes = 0;
            }
            $batch[] = $row;
            $bytes += $size;
        }
        if ($batch !== []) {
            DB::table($table)->insert($batch);
        }
    }

    /** Bulk inserts skip model casts, so JSON is encoded here. @param array<mixed> $value */
    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function date(?DateTimeImmutable $d): ?string
    {
        return $d?->setTimezone(new \DateTimeZone(config('app.timezone')))->format('Y-m-d H:i:s');
    }
}
