<?php

namespace App\Imports\Build;

use App\Support\PdfPageExtractor;
use RuntimeException;

/** Reads a PDF into the platform's page content. A class of its own so that tests can replace the Python step. */
class PageContentReader
{
    /**
     * @return list<array{page: int, text: string, page_type: string}>
     *
     * @throws RuntimeException when the extraction fails or prints no pages
     */
    public function read(string $path): array
    {
        $pages = PdfPageExtractor::parsePages(PdfPageExtractor::run($path));
        if ($pages === null) {
            throw new RuntimeException('Could not read page content from the extraction output.');
        }

        return array_map(fn (array $p): array => ['page' => (int) $p['page'], 'text' => (string) $p['text'], 'page_type' => (string) ($p['page_type'] ?? 'unknown')], array_values($pages));
    }
}
