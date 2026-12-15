<?php

namespace App\Imports\Contracts;

use App\Imports\Data\ParsedDocument;
use App\Imports\Data\ParsedProject;
use App\Imports\Exceptions\UnsupportedSourceException;

/**
 * Reads one file format and produces the normalised, source-neutral project. An adapter never writes to the
 * platform's own tables (spec 4.1).
 */
interface ProjectParser
{
    /** Short key used on the command line and stored in imports.source_format, e.g. "atlasti". */
    public function format(): string;

    /** Cheap check of file kind and version. Must not throw for a file of another kind: return false. */
    public function supports(string $path): bool;

    /**
     * @throws UnsupportedSourceException for an unknown version, a damaged file or one that is not a project of this format
     */
    public function parse(string $path): ParsedProject;

    /**
     * A readable stream of the original document (the PDF) for a parsed document. The caller closes it.
     * Differs from the draft in the spec by taking the project path: the adapter keeps no state between calls.
     *
     * @return resource
     */
    public function openDocument(string $path, ParsedDocument $document);
}
