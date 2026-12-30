<?php

namespace App\Imports\Data;

use InvalidArgumentException;

final readonly class ParsedDocument
{
    /**
     * @param  string  $sourceRef  stable reference inside the project (unique per document)
     * @param  string  $sourceGuid  the source's own id
     * @param  array<int, string>  $groups  names of the document groups it belongs to
     * @param  int  $pageCount  pages the source holds text for (0 for a document without a text layer)
     * @param  string  $contentHash  sha256 of the original file bytes, calculated by the adapter (the source's own hash is not trusted)
     * @param  array<int, string>|null  $pages  text of each page keyed by page number; null if the source gives no page text
     * @param  string|null  $unsupportedReason  set when the document cannot be imported (not a PDF, no text file); the rest of the import continues
     */
    public function __construct(
        public string $sourceRef,
        public string $sourceGuid,
        public string $name,
        public array $groups,
        public int $pageCount,
        public string $contentHash,
        public ?array $pages = null,
        public ?string $unsupportedReason = null,
    ) {
        if ($sourceRef === '' || $sourceGuid === '') {
            throw new InvalidArgumentException('A document needs a source reference and id.');
        }
        if ($pageCount < 0) {
            throw new InvalidArgumentException('Page count cannot be negative.');
        }
    }

    public function isSupported(): bool
    {
        return $this->unsupportedReason === null;
    }
}
