<?php

namespace App\Imports;

use App\Imports\Data\ParsedProject;

/**
 * The import report (spec 6.2): counts as in section 3, plus everything that was left out and why. Built from the
 * parsed project alone, so it can be produced without a database (dry run) and is the same when written to staging.
 * Lists keep their order; JSON objects may not (MySQL reorders object keys), so readers must not depend on key order.
 */
class ImportReportBuilder
{
    private const MAX_LISTED = 200;

    public function __construct(private readonly CodeClassifier $classifier = new CodeClassifier) {}

    /** @return array<string, mixed> */
    public function build(ParsedProject $p): array
    {
        $dups = DocumentDeduplicator::duplicates($p->documents);
        $docNames = [];
        foreach ($p->documents as $d) {
            $docNames[$d->sourceRef] = $d->name;
        }

        $unsupportedDocs = [];
        $noText = [];
        $groups = [];
        $pagesTotal = 0;
        $pagesStored = 0;
        $files = [];
        foreach ($p->documents as $d) {
            $pagesTotal += $d->pageCount;
            if ($d->contentHash !== '') {
                $files[$d->contentHash] = true;
            }
            if (! $d->isSupported()) {
                $unsupportedDocs[] = ['ref' => $d->sourceRef, 'name' => $d->name, 'reason' => $d->unsupportedReason];

                continue;
            }
            if ($d->pageCount === 0) {
                $noText[] = $d->name;
            }
            if (! isset($dups[$d->sourceRef]) && $d->pages !== null) {
                $pagesStored += count($d->pages);
            }
            foreach ($d->groups as $g) {
                $groups[$g] = ($groups[$g] ?? 0) + 1;
            }
        }
        $duplicates = [];
        foreach ($dups as $ref => $of) {
            $duplicates[] = ['name' => $docNames[$ref], 'duplicate_of' => $docNames[$of]];
        }

        $perCode = [];
        foreach ($p->codings as $c) {
            $perCode[$c->codeId] = ($perCode[$c->codeId] ?? 0) + 1;
        }
        $kinds = [CodeClassifier::PRIORITY_ACTION => 0, CodeClassifier::SCORE => 0, CodeClassifier::CONSTRAINT => 0, CodeClassifier::UNKNOWN => 0];
        $codes = [];
        $unused = [];
        foreach ($p->codes as $c) {
            $kind = $this->classifier->classify($c->name);
            $kinds[$kind]++;
            $n = $perCode[$c->sourceId] ?? 0;
            $codes[] = ['name' => $c->name, 'kind' => $kind, 'groups' => $c->groups, 'quotations' => $n];
            if ($n === 0) {
                $unused[] = $c->name;
            }
        }

        $authors = [];
        $cross = 0;
        $three = 0;
        $withComment = 0;
        foreach ($p->quotations as $q) {
            $authors[$q->author ?? '(unknown)'] = ($authors[$q->author ?? '(unknown)'] ?? 0) + 1;
            if ($q->spansPages()) {
                $cross++;
            }
            if ($q->endPage - $q->startPage >= 2) {
                $three++;
            }
            if ($q->comment !== null) {
                $withComment++;
            }
        }
        $merger = DuplicateQuotationMerger::for($p);
        $readable = count($p->quotations);
        $unsupported = count($p->unsupportedQuotations);

        return [
            'source' => [
                'format' => $p->sourceFormat,
                'version' => $p->sourceVersion,
                'project_name' => $p->name,
                'project_id' => $p->sourceId,
                'details' => $p->facts,
            ],
            'documents' => [
                'total' => count($p->documents),
                'distinct_files' => count($files),
                'supported' => count($p->documents) - count($unsupportedDocs),
                'unsupported' => $unsupportedDocs,
                'duplicates' => $duplicates,
                'without_text_layer' => $noText,
                'pages_counted_per_document' => $pagesTotal,
                'pages_stored' => $pagesStored,
                'groups' => $groups,
            ],
            'quotations' => [
                'in_source' => $readable + $unsupported + $p->uncodedQuotationCount,
                'coded' => $readable + $unsupported,
                'uncoded' => $p->uncodedQuotationCount,
                'staged' => $readable - $merger->repeated,
                // Quotations of duplicate documents: moved to the document that is kept, or merged into the same quotation there.
                'moved_from_duplicates' => $merger->moved,
                'merged_with_duplicates' => $merger->repeated,
                'unsupported_count' => $unsupported,
                'unsupported' => array_map(
                    fn (array $q): array => $q + ['document_name' => $docNames[$q['document']] ?? $q['document']],
                    array_slice($p->unsupportedQuotations, 0, self::MAX_LISTED),
                ),
                'cross_page' => $cross,
                'three_or_more_pages' => $three,
                'with_comment' => $withComment,
                'by_author' => $authors,
            ],
            'codes' => [
                'total' => count($p->codes),
                'by_kind' => $kinds,
                'unused' => $unused,
                'list' => $codes,
            ],
            'codings' => count($p->codings),
            'ignored' => $p->ignored,
            'warnings' => $p->warnings,
        ];
    }
}
