<?php

namespace App\Console\Commands;

use App\Imports\Anchoring\AnchorTier;
use App\Imports\Anchoring\NormalisedText;
use App\Imports\Anchoring\QuotationAnchorer;
use App\Imports\Anchoring\StagedQuotationSegmenter;
use App\Imports\Data\ParsedDocument;
use App\Imports\Data\ParsedQuotation;
use App\Imports\Exceptions\UnsupportedSourceException;
use App\Imports\ProjectParserRegistry;
use App\Support\PdfPageExtractor;
use Illuminate\Console\Command;
use Throwable;

/**
 * Measures how well the anchoring service places the coded quotations of a project file on the platform's page
 * content (spec 7). It reads the file, extracts every PDF with the platform's own extraction, and anchors every
 * quotation. It does not touch the database.
 */
class ImportAnchorBenchmark extends Command
{
    protected $signature = 'import:anchor-benchmark
        {format : Source format, for example atlasti}
        {path : Path to the project file on this server}
        {--cache= : Folder that keeps the extracted pages of each PDF, so a second run does not extract again}
        {--document=* : Only the documents with this source reference (repeat for more)}
        {--limit= : Only the first N documents}
        {--report= : Write the full result, with every quotation that was not exact, to this JSON file}';

    protected $description = 'Measure the anchoring of a project file\'s quotations on the platform\'s page content (no database changes)';

    public function handle(ProjectParserRegistry $registry, QuotationAnchorer $anchorer, StagedQuotationSegmenter $segmenter): int
    {
        $format = (string) $this->argument('format');
        $path = is_file((string) $this->argument('path')) ? realpath((string) $this->argument('path')) : false;
        if ($path === false || ! in_array($format, $registry->formats(), true)) {
            $this->error('Give a known format and a readable file.');

            return self::FAILURE;
        }
        $cache = $this->option('cache') ? rtrim((string) $this->option('cache'), '/') : null;
        if ($cache !== null && ! is_dir($cache) && ! mkdir($cache, 0775, true) && ! is_dir($cache)) {
            $this->error("Cannot create the cache folder {$cache}.");

            return self::FAILURE;
        }

        $parser = $registry->get($format);
        try {
            $project = $parser->parse($path);
        } catch (UnsupportedSourceException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $byDocument = [];
        foreach ($project->quotations as $q) {
            $byDocument[$q->documentRef][] = $q;
        }

        $documents = [];
        $seen = [];
        foreach ($project->documents as $d) {
            $only = (array) $this->option('document');
            if (! $d->isSupported() || ! isset($byDocument[$d->sourceRef]) || isset($seen[$d->contentHash]) || ($only !== [] && ! in_array($d->sourceRef, $only, true))) {
                continue; // unsupported, nothing coded, a duplicate of one already measured, or not asked for
            }
            $seen[$d->contentHash] = true;
            $documents[] = $d;
        }
        if ($this->option('limit') !== null) {
            $documents = array_slice($documents, 0, (int) $this->option('limit'));
        }

        $this->info(count($documents).' documents with coded quotations.');

        $totals = ['single' => $this->zero(), 'cross' => $this->zero()];
        $rows = [];
        $notExact = [];
        $started = microtime(true);
        $anchorSeconds = 0.0;

        foreach ($documents as $n => $document) {
            $pages = $this->platformPages($parser, $path, $document, $cache);
            if ($pages === null) {
                $this->warn('['.($n + 1).'/'.count($documents)."] {$document->name}: the PDF could not be extracted, skipped.");
                $rows[] = [$document->name, count($byDocument[$document->sourceRef]), 0, 0, 0, 0, 0, 'not extracted'];

                continue;
            }

            $doc = $this->zero();
            $t = microtime(true);
            /** @var ParsedQuotation $q */
            foreach ($byDocument[$document->sourceRef] as $q) {
                $segments = $segmenter->cut($q->startPage, $q->endPage, $q->startIndex, $q->endIndex, $q->text, $document->pages ?? []);
                $result = $anchorer->anchor($segments, $pages, $document->sourceRef);
                $kind = $q->endPage > $q->startPage ? 'cross' : 'single';
                $emptyPage = $result->tier === AnchorTier::PageOnly && NormalisedText::from($pages[$q->startPage] ?? '')->length < 50;
                if ($emptyPage) {
                    $totals[$kind]['page_only_empty'] = ($totals[$kind]['page_only_empty'] ?? 0) + 1;
                }
                $totals[$kind][$result->tier->value]++;
                $totals[$kind]['total']++;
                $doc[$result->tier->value]++;
                $doc['total']++;

                if ($result->tier !== AnchorTier::Exact) {
                    $notExact[] = [
                        'document' => $document->name, 'quotation' => $q->sourceRef, 'kind' => $kind, 'tier' => $result->tier->value,
                        'pages' => [$q->startPage, $q->endPage], 'start_offset' => $result->startOffset, 'end_offset' => $result->endOffset,
                        'segments' => $result->segments, 'text' => mb_substr($q->text, 0, 400),
                    ];
                }
            }
            $anchorer->forget($document->sourceRef);
            $anchorSeconds += microtime(true) - $t;

            $rows[] = [$document->name, $doc['total'], $doc['exact'], $doc['high'], $doc['approximate'], $doc['page_only'], count($pages), sprintf('%.1fs', microtime(true) - $t)];
            $this->line(sprintf('[%d/%d] %s: %d quotations, %d exact, %d page only', $n + 1, count($documents), mb_strimwidth($document->name, 0, 60, '...'), $doc['total'], $doc['exact'], $doc['page_only']));
        }

        $this->newLine();
        $this->table(['', 'Quotations', 'Exact', 'High', 'Approximate', 'Page only'], [
            $this->summaryRow('Single page', $totals['single']),
            $this->summaryRow('Cross page', $totals['cross']),
            $this->summaryRow('All', $this->add($totals['single'], $totals['cross'])),
        ]);
        $this->line(sprintf(
            'Page only because the platform has (almost) no text on the quotation\'s first page: %d single page, %d cross page. Matching cannot fix these.',
            $totals['single']['page_only_empty'] ?? 0,
            $totals['cross']['page_only_empty'] ?? 0,
        ));
        usort($rows, fn (array $a, array $b): int => $b[5] <=> $a[5]);
        $this->line('Documents with the most page-only quotations:');
        $this->table(['Document', 'Quotations', 'Exact', 'High', 'Approx.', 'Page only', 'Pages', 'Time'], array_slice($rows, 0, 12));
        $this->line(sprintf('Anchoring took %.1fs. Whole run %.1fs.', $anchorSeconds, microtime(true) - $started));

        if ($this->option('report')) {
            file_put_contents((string) $this->option('report'), json_encode(['totals' => $totals, 'documents' => $rows, 'not_exact' => $notExact], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $this->line('Report written to '.$this->option('report').'.');
        }

        return self::SUCCESS;
    }

    /** @return array<int, string>|null page number => the platform's page content */
    private function platformPages($parser, string $path, ParsedDocument $document, ?string $cache): ?array
    {
        $file = $cache !== null ? "{$cache}/{$document->contentHash}.json" : null;
        if ($file !== null && is_file($file)) {
            return json_decode((string) file_get_contents($file), true) ?: null;
        }

        $temp = tempnam(sys_get_temp_dir(), 'anchor-');
        try {
            $stream = $parser->openDocument($path, $document);
            $out = fopen($temp, 'wb');
            stream_copy_to_stream($stream, $out);
            fclose($stream);
            fclose($out);

            $parsed = PdfPageExtractor::parsePages(PdfPageExtractor::run($temp));
        } catch (Throwable $e) {
            $this->warn('  '.$e->getMessage());

            return null;
        } finally {
            @unlink($temp);
        }
        if ($parsed === null) {
            return null;
        }

        $pages = [];
        foreach ($parsed as $page) {
            $pages[(int) $page['page']] = (string) $page['text'];
        }
        if ($file !== null) {
            file_put_contents($file, json_encode($pages, JSON_UNESCAPED_UNICODE));
        }

        return $pages;
    }

    /** @return array<string, int> */
    private function zero(): array
    {
        return ['total' => 0, 'exact' => 0, 'high' => 0, 'approximate' => 0, 'page_only' => 0];
    }

    /** @param array<string, int> $a @param array<string, int> $b @return array<string, int> */
    private function add(array $a, array $b): array
    {
        $keys = ['total', 'exact', 'high', 'approximate', 'page_only'];

        return array_combine($keys, array_map(fn ($k) => $a[$k] + $b[$k], $keys));
    }

    /** @param array<string, int> $t @return list<string|int> */
    private function summaryRow(string $label, array $t): array
    {
        $pct = fn (int $n): string => $t['total'] > 0 ? sprintf('%d (%.1f%%)', $n, 100 * $n / $t['total']) : '0';

        return [$label, $t['total'], $pct($t['exact']), $pct($t['high']), $pct($t['approximate']), $pct($t['page_only'])];
    }
}
