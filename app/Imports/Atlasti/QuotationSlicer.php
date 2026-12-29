<?php

namespace App\Imports\Atlasti;

use OutOfRangeException;

/**
 * Recovers the text of a quotation from the page texts of one document (spec 3). Pages are 1-based. Indexes are
 * 1-based, inclusive and count characters (not bytes). A cross-page quotation is the start page from sIndex to its
 * end, every page in between in full, and the end page up to eIndex.
 */
final class QuotationSlicer
{
    /** @var array<int, int> */
    private array $lengths = [];

    /** @param  array<int, string>  $pages  page number => text */
    public function __construct(private readonly array $pages) {}

    /** @throws OutOfRangeException with a reason a person can read if the position does not fit the text */
    public function slice(int $startPage, int $endPage, int $startIndex, int $endIndex): string
    {
        if ($startPage < 1 || $endPage < $startPage || $startIndex < 1 || $endIndex < 1) {
            throw new OutOfRangeException('the position is not valid');
        }
        foreach ([$startPage, $endPage] as $p) {
            if (! isset($this->pages[$p])) {
                throw new OutOfRangeException("page {$p} has no text");
            }
        }

        if ($startPage === $endPage) {
            if ($endIndex < $startIndex || $endIndex > $this->length($startPage)) {
                throw new OutOfRangeException("characters {$startIndex}-{$endIndex} are outside page {$startPage}");
            }

            return mb_substr($this->pages[$startPage], $startIndex - 1, $endIndex - $startIndex + 1, 'UTF-8');
        }

        if ($startIndex > $this->length($startPage) || $endIndex > $this->length($endPage)) {
            throw new OutOfRangeException("the position is outside pages {$startPage}-{$endPage}");
        }

        $text = mb_substr($this->pages[$startPage], $startIndex - 1, null, 'UTF-8');
        for ($p = $startPage + 1; $p < $endPage; $p++) {
            if (! isset($this->pages[$p])) {
                throw new OutOfRangeException("page {$p} has no text");
            }
            $text .= $this->pages[$p];
        }

        return $text.mb_substr($this->pages[$endPage], 0, $endIndex, 'UTF-8');
    }

    private function length(int $page): int
    {
        return $this->lengths[$page] ??= mb_strlen($this->pages[$page], 'UTF-8');
    }
}
