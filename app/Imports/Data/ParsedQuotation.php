<?php

namespace App\Imports\Data;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class ParsedQuotation
{
    /**
     * @param  string  $documentRef  sourceRef of the ParsedDocument it belongs to
     * @param  int  $startPage  1-based
     * @param  int|null  $startIndex  1-based, inclusive, in characters within the start page; null if the source has none
     * @param  string  $text  the quotation text, recovered by the adapter
     * @param  array<string, mixed>  $sourcePosition  the source's own position, stored as JSON
     */
    public function __construct(
        public string $sourceRef,
        public string $sourceGuid,
        public string $documentRef,
        public int $startPage,
        public int $endPage,
        public ?int $startIndex,
        public ?int $endIndex,
        public string $text,
        public ?string $comment = null,
        public ?string $author = null,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $modifiedAt = null,
        public array $sourcePosition = [],
    ) {
        if ($sourceRef === '' || $sourceGuid === '' || $documentRef === '') {
            throw new InvalidArgumentException('A quotation needs a source reference, id and document.');
        }
        if ($startPage < 1 || $endPage < $startPage) {
            throw new InvalidArgumentException("Invalid page range {$startPage}-{$endPage}.");
        }
        if (($startIndex === null) !== ($endIndex === null)) {
            throw new InvalidArgumentException('Give both character indexes or neither.');
        }
        if ($startIndex !== null && ($startIndex < 1 || $endIndex < 1 || ($startPage === $endPage && $endIndex < $startIndex))) {
            throw new InvalidArgumentException("Invalid character range {$startIndex}-{$endIndex}.");
        }
    }

    public function spansPages(): bool
    {
        return $this->endPage > $this->startPage;
    }
}
