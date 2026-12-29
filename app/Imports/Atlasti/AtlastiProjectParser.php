<?php

namespace App\Imports\Atlasti;

use App\Imports\Contracts\ProjectParser;
use App\Imports\Data\ParsedCode;
use App\Imports\Data\ParsedCoding;
use App\Imports\Data\ParsedDocument;
use App\Imports\Data\ParsedProject;
use App\Imports\Data\ParsedQuotation;
use App\Imports\Exceptions\UnsupportedSourceException;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMXPath;
use OutOfRangeException;

/**
 * The Atlas.ti adapter. Reads a .atlasti project (spec 3, Appendix A) into the normalised project. Nothing here
 * writes to the database, and the `pass` attribute of the project element is never read.
 */
class AtlastiProjectParser implements ProjectParser
{
    public const FORMAT = 'atlasti';

    public const NS = 'http://www.atlasti.com/hu/desktop/ns2015';

    /** Project file versions this adapter accepts. This is the file format version, not the version of the Atlas.ti app. */
    public const SUPPORTED_VERSIONS = '26.x';

    /** The only file version and app checked against a real project. Other 26.x files are parsed with a warning. */
    public const VERIFIED_VERSION = '26.0.102';

    public const VERIFIED_CREATOR = 'ATLAS.ti for Windows';

    public function format(): string
    {
        return self::FORMAT;
    }

    public function supports(string $path): bool
    {
        try {
            $archive = ProjectArchive::open($path);
            $dom = $this->loadXml($archive->read(ProjectArchive::PROJECT_ENTRY));
            $archive->close();

            return $this->isSupportedVersion($dom->documentElement->getAttribute('version'));
        } catch (UnsupportedSourceException) {
            return false;
        }
    }

    public function parse(string $path): ParsedProject
    {
        $archive = ProjectArchive::open($path);
        try {
            return $this->build($archive);
        } finally {
            $archive->close();
        }
    }

    public function openDocument(string $path, ParsedDocument $document)
    {
        $archive = ProjectArchive::open($path);
        try {
            $dom = $this->loadXml($archive->read(ProjectArchive::PROJECT_ENTRY));
            $media = $this->readMedia($dom);
            foreach ($this->children($this->first($dom->documentElement, 'documents'), 'document') as $d) {
                if ($d->getAttribute('guid') !== $document->sourceGuid) {
                    continue;
                }
                $entry = $this->pdfEntry($archive, $media, $d)['entry'] ?? null;
                if ($entry === null) {
                    break;
                }
                $source = $archive->stream($entry);
                // Copy, so the stream stays valid after the archive is closed.
                $copy = fopen('php://temp/maxmemory:8388608', 'w+b');
                stream_copy_to_stream($source, $copy);
                fclose($source);
                rewind($copy);

                return $copy;
            }
            throw UnsupportedSourceException::damaged('Atlas.ti', "the document \"{$document->name}\" has no readable PDF.");
        } finally {
            $archive->close();
        }
    }

    private function build(ProjectArchive $archive): ParsedProject
    {
        $dom = $this->loadXml($archive->read(ProjectArchive::PROJECT_ENTRY));
        $root = $dom->documentElement;
        $version = $root->getAttribute('version');
        if (! $this->isSupportedVersion($version)) {
            throw UnsupportedSourceException::unsupportedVersion('Atlas.ti', $version === '' ? '(none)' : $version, [self::SUPPORTED_VERSIONS]);
        }

        $warnings = $this->compatibilityWarnings($version, $root->getAttribute('creator'));
        $decoder = new CommentDecoder;

        $users = [];
        foreach ($this->children($this->first($root, 'users'), 'user') as $u) {
            $users[$u->getAttribute('guid')] = $u->getAttribute('name');
        }

        $hu = $this->first($root, 'hermUnit');
        if ($hu === null || $hu->getAttribute('guid') === '') {
            throw UnsupportedSourceException::damaged('Atlas.ti', 'the project element is missing.');
        }
        // The project password (attribute "pass") is deliberately never read.
        $projectGuid = $hu->getAttribute('guid');
        $projectName = $hu->getAttribute('name');

        $media = $this->readMedia($dom);

        // Group membership
        $docGroups = $this->groupMembership($root, 'documentGroups', 'documentGroup');
        $codeGroups = $this->groupMembership($root, 'tagGroups', 'tagGroup');

        // Codes
        $codes = [];
        $codeIds = [];
        foreach ($this->children($this->first($root, 'tags'), 'tag') as $t) {
            $guid = $t->getAttribute('guid');
            $description = $this->comment($archive, $decoder, $t, 'code '.$t->getAttribute('name'), $warnings);
            $codes[] = new ParsedCode($guid, $t->getAttribute('name'), $codeGroups[$guid] ?? [], $description);
            $codeIds[$guid] = true;
        }

        // Links: code -> quotation
        $linksNode = $this->first($root, 'links');
        $ignored = [];
        $codesOf = [];
        $badLinks = 0;
        $dupLinks = 0;
        foreach ($linksNode ? $this->elements($linksNode) : [] as $l) {
            if ($l->localName !== 'tagQuotLink') {
                $ignored['links of type '.$l->localName] = ($ignored['links of type '.$l->localName] ?? 0) + 1;

                continue;
            }
            $code = $l->getAttribute('source_guid');
            $quot = $l->getAttribute('target_guid');
            if (! isset($codeIds[$code]) || $quot === '') {
                $badLinks++;

                continue;
            }
            if (isset($codesOf[$quot][$code])) {
                $dupLinks++;

                continue;
            }
            $codesOf[$quot][$code] = true;
        }
        if ($badLinks > 0) {
            $warnings[] = "{$badLinks} coding(s) refer to a code that does not exist and were skipped.";
        }
        if ($dupLinks > 0) {
            $warnings[] = "{$dupLinks} duplicate coding(s) were merged.";
        }

        // Documents and quotations
        $documents = [];
        $quotations = [];
        $codings = [];
        $unsupported = [];
        $uncoded = 0;
        $seenQuotations = [];
        $pdfHashes = [];
        $plutCache = [];
        $plutFiles = [];
        $plutPages = 0;

        foreach ($this->children($this->first($root, 'documents'), 'document') as $d) {
            $guid = $d->getAttribute('guid');
            $ref = $d->getAttribute('number') !== '' ? $d->getAttribute('number') : $guid;
            $name = $d->getAttribute('name');
            $groups = $docGroups[$guid] ?? [];

            $reason = null;
            $pages = null;
            $hash = '';
            $found = $this->pdfEntry($archive, $media, $d);
            if (isset($found['reason'])) {
                $reason = $found['reason'];
            } else {
                $hash = $pdfHashes[$found['entry']] ??= $this->hashEntry($archive, $found['entry']);
                $plutEntry = $found['plut'];
                if ($plutEntry === null) {
                    $reason = 'it has no text file (PLUT), so quotations cannot be read';
                } else {
                    try {
                        if (! isset($plutCache[$plutEntry])) {
                            $r = (new PlutReader)->read($archive->read($plutEntry));
                            $plutCache[$plutEntry] = $r->pages;
                            $plutFiles[$plutEntry] = true;
                            $plutPages += count($r->pages);
                            foreach ($r->warnings as $w) {
                                $warnings[] = "{$name}: {$w}";
                            }
                        }
                        $pages = $plutCache[$plutEntry];
                    } catch (UnsupportedSourceException $e) {
                        if ($e->getCode() === UnsupportedSourceException::VERSION) {
                            throw $e;
                        }
                        $reason = 'its text file (PLUT) is damaged: '.$e->getMessage();
                    }
                }
            }

            $pageCount = $pages === null || $pages === [] ? 0 : max(array_keys($pages));
            if ($pages !== null && count($pages) !== $pageCount) {
                $warnings[] = "{$name}: page numbers in the text file are not continuous.";
            }
            $documents[] = new ParsedDocument($ref, $guid, $name, $groups, $pageCount, $hash, $pages, $reason);

            $slicer = $pages === null ? null : new QuotationSlicer($pages);
            foreach ($this->children($d, 'layer') as $layer) {
                foreach ($this->children($layer, 'quotation') as $q) {
                    $qGuid = $q->getAttribute('guid');
                    if (! isset($codesOf[$qGuid])) {
                        $uncoded++;

                        continue;
                    }
                    $qRef = $ref.':'.($q->getAttribute('number') !== '' ? $q->getAttribute('number') : $qGuid);
                    if (isset($seenQuotations[$qGuid])) {
                        throw UnsupportedSourceException::damaged('Atlas.ti', "the quotation {$qGuid} appears twice.");
                    }
                    $seenQuotations[$qGuid] = true;

                    if ($slicer === null) {
                        $unsupported[] = ['ref' => $qRef, 'document' => $ref, 'reason' => "the document \"{$name}\" is not supported: {$reason}"];

                        continue;
                    }

                    $loc = $this->first($this->first($q, 'location'), 'pdfIndexLoc');
                    if ($loc === null) {
                        $unsupported[] = ['ref' => $qRef, 'document' => $ref, 'reason' => 'the quotation has no PDF text position'];

                        continue;
                    }
                    $pos = [];
                    foreach (['sPage', 'ePage', 'sIndex', 'eIndex'] as $a) {
                        $v = $loc->getAttribute($a);
                        $pos[$a] = ctype_digit($v) ? (int) $v : null;
                    }
                    if (in_array(null, $pos, true)) {
                        $unsupported[] = ['ref' => $qRef, 'document' => $ref, 'reason' => 'the quotation position is incomplete'];

                        continue;
                    }

                    try {
                        $text = $slicer->slice($pos['sPage'], $pos['ePage'], $pos['sIndex'], $pos['eIndex']);
                    } catch (OutOfRangeException $e) {
                        $unsupported[] = ['ref' => $qRef, 'document' => $ref, 'reason' => $e->getMessage()];

                        continue;
                    }
                    if (trim($text) === '') {
                        $unsupported[] = ['ref' => $qRef, 'document' => $ref, 'reason' => 'the quotation text is empty'];

                        continue;
                    }

                    $quotations[] = new ParsedQuotation(
                        sourceRef: $qRef,
                        sourceGuid: $qGuid,
                        documentRef: $ref,
                        startPage: $pos['sPage'],
                        endPage: $pos['ePage'],
                        startIndex: $pos['sIndex'],
                        endIndex: $pos['eIndex'],
                        text: $text,
                        comment: $this->comment($archive, $decoder, $q, "quotation {$qRef}", $warnings),
                        author: $users[$q->getAttribute('cUser')] ?? null,
                        createdAt: $this->date($q->getAttribute('cDate')),
                        modifiedAt: $this->date($q->getAttribute('mDate')),
                        sourcePosition: ['type' => 'pdfIndexLoc'] + $pos,
                    );
                    foreach (array_keys($codesOf[$qGuid]) as $codeId) {
                        $codings[] = new ParsedCoding($codeId, $qGuid);
                    }
                }
            }
        }

        $this->assertHasContent($version, count($codes), count($quotations), count($unsupported), $uncoded);

        // Coded quotations that sit outside any document (not expected): count them so nothing disappears silently.
        $known = count($seenQuotations) + $uncoded;
        $all = (new DOMXPath($dom))->query('//*[local-name()="quotation"]')->length;
        if ($all !== $known) {
            $warnings[] = ($all - $known).' quotation(s) are not inside a document and were ignored.';
        }
        $orphans = array_diff_key($codesOf, $seenQuotations);
        if ($orphans !== []) {
            $warnings[] = count($orphans).' coding target(s) are not quotations of any document and were ignored.';
        }

        foreach (['memos' => 'memo', 'networkViews' => 'networkView'] as $parent => $child) {
            $n = count($this->children($this->first($root, $parent), $child));
            if ($n > 0) {
                $ignored[$parent] = $n;
            }
        }
        $relations = $this->first($root, 'relations');
        $nRel = $relations ? count($this->elements($relations)) : 0;
        if ($nRel > 0) {
            $ignored['relation types'] = $nRel;
        }
        if ($archive->unexpectedEntries() !== []) {
            $ignored['archive entries not used'] = count($archive->unexpectedEntries());
        }

        return new ParsedProject(
            sourceFormat: self::FORMAT,
            sourceId: $projectGuid,
            sourceVersion: $version,
            name: $projectName,
            documents: $documents,
            codes: $codes,
            quotations: $quotations,
            codings: $codings,
            uncodedQuotationCount: $uncoded,
            unsupportedQuotations: $unsupported,
            ignored: $ignored,
            warnings: $warnings,
            facts: [
                'creator' => $root->getAttribute('creator'),
                'creator_version' => $root->getAttribute('creatorVersion'),
                'saved' => $root->getAttribute('saved'),
                'users' => array_values($users),
                'text_files' => count($plutFiles),
                'text_file_pages' => $plutPages,
            ],
        );
    }

    private function isSupportedVersion(string $version): bool
    {
        return preg_match('/^26\.\d+\.\d+$/D', $version) === 1;
    }

    /** @return array<int, string> */
    private function compatibilityWarnings(string $version, string $creator): array
    {
        $warnings = [];

        if ($version !== self::VERIFIED_VERSION) {
            $warnings[] = "This project uses Atlas.ti file version {$version}. The import has only been tested with version ".self::VERIFIED_VERSION.'. Compare some imported quotations with Atlas.ti before relying on the results.';
        }

        if ($creator !== self::VERIFIED_CREATOR) {
            $source = $creator === '' ? 'an unknown application' : "\"{$creator}\"";
            $warnings[] = "This project was saved by {$source}. The import has only been tested with projects saved by ".self::VERIFIED_CREATOR.'. Compare some imported quotations with Atlas.ti before relying on the results.';
        }

        return $warnings;
    }

    /** A changed file format can look like an empty project, so an empty result stops the import. */
    private function assertHasContent(string $version, int $codes, int $quotations, int $unsupported, int $uncoded): void
    {
        if ($codes > 0 && $quotations > 0) {
            return;
        }

        $reason = match (true) {
            $codes === 0 => 'no codes were found in the project.',
            $unsupported > 0 => "none of its {$unsupported} coded quotation(s) could be read.",
            default => "no coded quotations were found in the project ({$uncoded} quotation(s) without a code).",
        };

        if (version_compare($version, self::VERIFIED_VERSION, '>')) {
            $reason .= " The project uses file version {$version}, which is newer than the tested version ".self::VERIFIED_VERSION.'. The file format may have changed. If the project does contain coded quotations, send the file to the development team.';
        }

        throw UnsupportedSourceException::nothingToImport('Atlas.ti', $reason);
    }

    /** @return array<string, array{content: string, ext: string, name: string, attachment: string|null}> keyed by medium guid, plus content types under '#types' */
    private function readMedia(DOMDocument $dom): array
    {
        $root = $dom->documentElement;
        $types = [];
        foreach ($this->children($this->first($root, 'contents'), 'content') as $c) {
            $types[$c->getAttribute('id')] = $c->getAttribute('type');
        }
        $media = ['#types' => $types];
        foreach ($this->children($this->first($root, 'media'), 'medium') as $m) {
            $att = null;
            foreach ($this->children($m, 'attachment') as $a) {
                if ($a->getAttribute('type') === 'pdfLookup') {
                    $att = $a->getAttribute('loc');
                }
            }
            $media[$m->getAttribute('guid')] = [
                'content' => $m->getAttribute('content'),
                'ext' => strtolower($m->getAttribute('ext')),
                'name' => $m->getAttribute('name'),
                'attachment' => $att,
            ];
        }

        return $media;
    }

    /**
     * Locates the PDF (and its text file) of a document element.
     *
     * @return array{entry?: string, plut?: string|null, reason?: string}
     */
    private function pdfEntry(ProjectArchive $archive, array $media, DOMElement $document): array
    {
        $m = $media[$document->getAttribute('medium')] ?? null;
        if (! is_array($m) || $m['content'] === '') {
            return ['reason' => 'it has no file attached'];
        }
        if ($m['ext'] !== 'pdf' || ($media['#types'][$m['content']] ?? '') !== 'pdf') {
            return ['reason' => 'it is not a PDF'];
        }
        $entry = $archive->locate($m['content'], 'content');
        if ($entry === null) {
            return ['reason' => 'its file is missing from the project'];
        }
        if ($archive->head($entry, 5) !== '%PDF-') {
            return ['reason' => 'its file is not a PDF'];
        }
        $plut = $m['attachment'] !== null ? $archive->locate($m['content'], $m['attachment']) : null;

        return ['entry' => $entry, 'plut' => $plut];
    }

    private function hashEntry(ProjectArchive $archive, string $entry): string
    {
        $stream = $archive->stream($entry);
        $ctx = hash_init('sha256');
        while (! feof($stream)) {
            $chunk = fread($stream, 1_048_576);
            if ($chunk === false) {
                break;
            }
            hash_update($ctx, $chunk);
        }
        fclose($stream);

        return hash_final($ctx);
    }

    /** @return array<string, array<int, string>> member guid => group names */
    private function groupMembership(DOMElement $root, string $container, string $group): array
    {
        $out = [];
        $groups = $this->first($this->first($root, 'groups'), $container);
        foreach ($this->children($groups, $group) as $g) {
            foreach ($this->children($g, 'item') as $item) {
                $out[$item->getAttribute('target_guid')][] = $g->getAttribute('name');
            }
        }

        return $out;
    }

    /** @param  array<int, string>  $warnings */
    private function comment(ProjectArchive $archive, CommentDecoder $decoder, DOMElement $owner, string $label, array &$warnings): ?string
    {
        $c = $this->first($owner, 'comment');
        if ($c === null) {
            return null;
        }
        $entry = $archive->locate($c->getAttribute('content'), 'content');
        $text = $entry === null ? null : $decoder->decode($archive->read($entry));
        if ($text === null) {
            $warnings[] = "The comment of {$label} could not be read and was skipped.";

            return null;
        }

        return $text;
    }

    private function date(string $value): ?DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));

        return $d === false ? null : $d;
    }

    private function loadXml(string $xml): DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw UnsupportedSourceException::damaged('Atlas.ti', 'the project file contains a document type declaration, which is not allowed.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument;
            $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $ok || $dom->documentElement === null) {
            throw UnsupportedSourceException::damaged('Atlas.ti', 'project.aprx is not valid XML.');
        }
        if ($dom->documentElement->localName !== 'storedHU' || $dom->documentElement->namespaceURI !== self::NS) {
            throw UnsupportedSourceException::notAProject('Atlas.ti', 'project.aprx is not an Atlas.ti project.');
        }

        return $dom;
    }

    private function first(?DOMElement $parent, string $name): ?DOMElement
    {
        return $parent === null ? null : ($this->children($parent, $name)[0] ?? null);
    }

    /** @return array<int, DOMElement> */
    private function children(?DOMElement $parent, string $name): array
    {
        $out = [];
        foreach ($parent === null ? [] : $this->elements($parent) as $c) {
            if ($c->localName === $name) {
                $out[] = $c;
            }
        }

        return $out;
    }

    /** @return array<int, DOMElement> */
    private function elements(DOMElement $parent): array
    {
        $out = [];
        foreach ($parent->childNodes as $c) {
            if ($c instanceof DOMElement) {
                $out[] = $c;
            }
        }

        return $out;
    }
}
