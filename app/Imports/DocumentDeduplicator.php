<?php

namespace App\Imports;

use App\Imports\Data\ParsedDocument;

/** Finds documents that are the same file added twice, by the hash of the file (spec 6.2). */
class DocumentDeduplicator
{
    /**
     * @param  array<int, ParsedDocument>  $documents
     * @return array<string, string> source ref of a duplicate => source ref of the first document with the same content
     */
    public static function duplicates(array $documents): array
    {
        $first = [];
        $out = [];
        foreach ($documents as $d) {
            if (! $d->isSupported() || $d->contentHash === '') {
                continue;
            }
            if (isset($first[$d->contentHash])) {
                $out[$d->sourceRef] = $first[$d->contentHash];
            } else {
                $first[$d->contentHash] = $d->sourceRef;
            }
        }

        return $out;
    }
}
