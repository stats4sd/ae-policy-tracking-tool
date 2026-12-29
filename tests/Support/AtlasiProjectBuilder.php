<?php

namespace Tests\Support;

use InvalidArgumentException;
use ZipArchive;

/**
 * Builds a small, valid .atlasti project (a zip) for tests, so the importer tests
 * do not depend on the 420 MB Kenya file. It mirrors the structure verified on the
 * Kenya project (see docs/specs/atlas-ti-import-tool-claude.md, section 3 and Appendix A).
 *
 * Usage:
 *   $path = AtlasiProjectBuilder::make()
 *       ->document('Doc A', ["Page one text.", "Page two text."])
 *       ->code('1.1_Integrate AE and RA')
 *       ->quotation('Doc A', 1, 1, 1, 4, codes: ['1.1_Integrate AE and RA'])
 *       ->write();
 *
 * Quotation positions use the Atlas convention: 1-based pages, 1-based inclusive
 * character indexes (characters, not bytes).
 */
class AtlasiProjectBuilder
{
    public const NS = 'http://www.atlasti.com/hu/desktop/ns2015';

    public const USER_GUID = '4801F9BC-4FBE-4EFF-A3BA-56B26E5678AA';

    public const SYSTEM_USER_GUID = 'C32A2BD5-537F-4838-8B17-DF9EFBAFDF4B';

    public const PROJECT_PASSWORD = 'f76ec07d2b20139fa4225daf';

    /** @var array<string, array{name: string, pages: array<int, string>, pdf: string, plut: string|null, sameAs: string|null, guid: string, mediumGuid: string}> */
    private array $documents = [];

    /** @var array<string, array{guid: string, comment: string|null}> */
    private array $codes = [];

    /** @var array<int, array{doc: string, sPage: int, ePage: int, sIndex: int, eIndex: int, codes: array<int, string>, comment: string|null, guid: string}> */
    private array $quotations = [];

    /** @var array<string, array<int, string>> */
    private array $documentGroups = [];

    /** @var array<string, array<int, string>> */
    private array $codeGroups = [];

    private string $version = '26.0.102';

    private string $creator = 'ATLAS.ti for Windows';

    private string $creatorVersion = '26.1.2.34710';

    private bool $bom = true;

    private bool $wrongMd5 = false;

    private ?string $xmlOverride = null;

    /** @var array<string, string> extra raw zip entries (name => bytes) */
    private array $extraEntries = [];

    private int $counter = 0;

    public static function make(): self
    {
        return new self;
    }

    /**
     * @param  array<int, string>  $pages  text of each page, in order. An empty array gives a PDF with a 12-byte (zero page) PLUT.
     */
    public function document(string $name, array $pages, ?string $pdf = null): self
    {
        $this->documents[$name] = [
            'name' => $name,
            'pages' => array_values($pages),
            'pdf' => $pdf ?? $this->fakePdf($name),
            'plut' => null,
            'sameAs' => null,
            'guid' => $this->guid(),
            'mediumGuid' => $this->guid(),
        ];

        return $this;
    }

    /** A second Atlas document that points at the same medium (same PDF added twice). */
    public function duplicateDocument(string $name, string $of): self
    {
        $this->documents[$name] = $this->documents[$of] + [];
        $this->documents[$name]['name'] = $name;
        $this->documents[$name]['guid'] = $this->guid();
        $this->documents[$name]['sameAs'] = $of;

        return $this;
    }

    /** Replace the PLUT bytes of a document (to test malformed files). */
    public function rawPlut(string $document, string $bytes): self
    {
        $this->documents[$document]['plut'] = $bytes;

        return $this;
    }

    public function code(string $name, ?string $comment = null): self
    {
        $this->codes[$name] = ['guid' => $this->guid(), 'comment' => $comment];

        return $this;
    }

    /**
     * @param  array<int, string>  $codes  names of codes already added with code()
     */
    public function quotation(string $document, int $sPage, int $ePage, int $sIndex, int $eIndex, array $codes = [], ?string $comment = null): self
    {
        foreach ($codes as $c) {
            if (! isset($this->codes[$c])) {
                throw new InvalidArgumentException("Unknown code {$c}");
            }
        }
        $this->quotations[] = compact('document', 'sPage', 'ePage', 'sIndex', 'eIndex', 'codes', 'comment') + ['doc' => $document, 'guid' => $this->guid()];

        return $this;
    }

    /** @param array<int, string> $documents */
    public function documentGroup(string $name, array $documents): self
    {
        $this->documentGroups[$name] = $documents;

        return $this;
    }

    /** @param array<int, string> $codes */
    public function codeGroup(string $name, array $codes): self
    {
        $this->codeGroups[$name] = $codes;

        return $this;
    }

    public function version(string $version): self
    {
        $this->version = $version;

        return $this;
    }

    public function creator(string $creator): self
    {
        $this->creator = $creator;

        return $this;
    }

    public function withoutBom(): self
    {
        $this->bom = false;

        return $this;
    }

    /** Make every md5 attribute wrong, as in 34 of the 85 Kenya PDFs. */
    public function withWrongMd5(): self
    {
        $this->wrongMd5 = true;

        return $this;
    }

    /** Use this exact text as project.aprx (to test hostile XML). */
    public function xml(string $xml): self
    {
        $this->xmlOverride = $xml;

        return $this;
    }

    public function extraEntry(string $name, string $bytes): self
    {
        $this->extraEntries[$name] = $bytes;

        return $this;
    }

    /** Write the zip and return its path. */
    public function write(?string $path = null): string
    {
        $path ??= tempnam(sys_get_temp_dir(), 'atlasti_').'.atlasti';
        @unlink($path);

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot create zip');
        }

        $contents = [];   // cnt id => ['md5','size']
        $media = [];      // medium guid => [...]
        $docXml = '';

        foreach ($this->documents as $name => $d) {
            $src = $this->documents[$d['sameAs'] ?? $name];
            $pdf = $src['pdf'];
            $md5 = strtoupper(md5($pdf));
            $cnt = "cnt_{$md5}_".strlen($pdf);
            $plut = $src['plut'] ?? $this->plut($src['pages']);
            $att = 'a_'.strtoupper(md5($plut)).'_'.strlen($plut);

            if ($d['sameAs'] === null) {
                $zip->addFromString("contents/{$cnt}/content", $pdf);
                $zip->addFromString("contents/{$cnt}/{$att}", $plut);
                $contents[$cnt] = ['md5' => $this->wrongMd5 ? strtoupper(md5('x'.$md5)) : $md5, 'size' => strlen($pdf), 'type' => 'pdf'];
                $media[$src['mediumGuid']] = ['cnt' => $cnt, 'name' => $name.'.pdf', 'att' => $att, 'size' => strlen($plut), 'md5' => $this->wrongMd5 ? strtoupper(md5('y'.$att)) : strtoupper(md5($plut))];
            }
        }

        $commentXml = function (?string $text, string $parent) use ($zip, &$contents): string {
            if ($text === null) {
                return '';
            }
            $bytes = $this->commentContainer($text);
            $id = 'cnt_'.strtoupper(md5($bytes)).'_'.strlen($bytes);
            $zip->addFromString("contents/{$id}/content", $bytes);
            $contents[$id] = ['md5' => strtoupper(md5($bytes)), 'size' => strlen($bytes), 'type' => 'atext3'];

            return '<comment guid="'.$this->guid().'" cDate="2026-05-22T04:50:08Z" cUser="'.self::USER_GUID.'" content="'.$id.'" mDate="2026-05-22T04:50:08Z" mUser="'.self::USER_GUID.'"/>';
        };

        $number = 0;
        foreach ($this->documents as $name => $d) {
            $quots = '';
            foreach ($this->quotations as $q) {
                if ($q['doc'] !== $name) {
                    continue;
                }
                $quots .= '<quotation number="'.(++$number).'" guid="'.$q['guid'].'" cDate="2026-05-22T04:50:08Z" cUser="'.self::USER_GUID.'" mDate="2026-05-22T04:50:08Z" mUser="'.self::USER_GUID.'" name="">'
                    .'<location><pdfIndexLoc eIndex="'.$q['eIndex'].'" ePage="'.$q['ePage'].'" sIndex="'.$q['sIndex'].'" sPage="'.$q['sPage'].'"/></location>'
                    .$commentXml($q['comment'], 'quotation')
                    .'</quotation>';
            }
            $docXml .= '<document number="'.(++$this->counter).'" guid="'.$d['guid'].'" cDate="2026-05-10T08:51:42Z" cUser="'.self::USER_GUID.'" mDate="2026-05-10T08:51:42Z" mUser="'.self::USER_GUID.'" medium="'.$this->documents[$d['sameAs'] ?? $name]['mediumGuid'].'" name="'.$this->e($name).'">'
                .'<layer guid="'.$this->guid().'" cDate="2026-05-10T08:51:42Z" cUser="'.self::USER_GUID.'" mDate="2026-05-10T08:51:42Z" mUser="'.self::USER_GUID.'" name="">'.$quots.'</layer></document>';
        }

        $tagXml = '';
        foreach ($this->codes as $name => $c) {
            $inner = $commentXml($c['comment'], 'tag');
            $tagXml .= '<tag guid="'.$c['guid'].'" cDate="2026-05-10T09:26:02Z" cUser="'.self::USER_GUID.'" color="3EA79AC8-0C41-400F-B9CF-F2894D4D740B" mDate="2026-06-01T11:16:20Z" mUser="'.self::USER_GUID.'" name="'.$this->e($name).'"'.($inner === '' ? '/>' : '>'.$inner.'</tag>');
        }

        $linkXml = '';
        foreach ($this->quotations as $q) {
            foreach ($q['codes'] as $c) {
                $linkXml .= '<tagQuotLink guid="'.$this->guid().'" source_guid="'.$this->codes[$c]['guid'].'" target_guid="'.$q['guid'].'" cDate="2026-06-16T12:38:16Z" cUser="'.self::USER_GUID.'" mDate="2026-06-16T12:38:16Z" mUser="'.self::USER_GUID.'" name=""/>';
            }
        }

        $contentXml = '';
        foreach ($contents as $id => $c) {
            $contentXml .= '<content id="'.$id.'" md5="'.$c['md5'].'" excluded="false" loc="'.$id.'" size="'.$c['size'].'" type="'.$c['type'].'"/>';
        }
        $mediumXml = '';
        foreach ($media as $g => $m) {
            $mediumXml .= '<medium guid="'.$g.'" content="'.$m['cnt'].'" ext="pdf" linked="false" name="'.$this->e($m['name']).'"><attachment md5="'.$m['md5'].'" loc="'.$m['att'].'" size="'.$m['size'].'" type="pdfLookup"/></medium>';
        }

        $dgXml = '';
        foreach ($this->documentGroups as $g => $docs) {
            $dgXml .= '<documentGroup guid="'.$this->guid().'" name="'.$this->e($g).'">'
                .implode('', array_map(fn ($n) => '<item target_guid="'.$this->documents[$n]['guid'].'"/>', $docs)).'</documentGroup>';
        }
        $tgXml = '';
        foreach ($this->codeGroups as $g => $codes) {
            $tgXml .= '<tagGroup guid="'.$this->guid().'" name="'.$this->e($g).'">'
                .implode('', array_map(fn ($n) => '<item target_guid="'.$this->codes[$n]['guid'].'"/>', $codes)).'</tagGroup>';
        }

        $xml = $this->xmlOverride ?? ('<?xml version="1.0" encoding="utf-8"?>'
            .'<storedHU xmlns="'.self::NS.'" allowDuplicateCodings="false" creator="'.$this->e($this->creator).'" creatorVersion="'.$this->creatorVersion.'" hasAHtml1Content="false" hasLinkedMedia="false" method="AML (ATLAS Markup Language)" saved="2026-10-05T09:57:05Z" version="'.$this->version.'">'
            .'<users><user guid="'.self::USER_GUID.'" name="Test Coder"/><user guid="'.self::SYSTEM_USER_GUID.'" name="ATLAS.ti"/></users>'
            .'<hermUnit guid="E8BAEE55-F274-4217-88EE-000000000001" cDate="2026-05-10T08:50:37Z" cUser="'.self::USER_GUID.'" defMemoType="Memo" mDate="2026-08-31T11:45:00Z" mUser="'.self::USER_GUID.'" name="Test project" pass="'.self::PROJECT_PASSWORD.'" saveId="4AF2D502-3528-436E-A59C-000000000001"/>'
            .'<contents>'.$contentXml.'</contents><media>'.$mediumXml.'</media><mediaLinks/>'
            .'<documents>'.$docXml.'</documents><tags>'.$tagXml.'</tags><memos/>'
            .'<groups><documentGroups>'.$dgXml.'</documentGroups><memoGroups/><networkGroups/><tagGroups>'.$tgXml.'</tagGroups></groups>'
            .'<relations/><links>'.$linkXml.'</links><queryTerms/>'
            .'</storedHU>');

        $zip->addFromString('project.aprx', ($this->bom ? "\xEF\xBB\xBF" : '').$xml);
        foreach ($this->extraEntries as $n => $b) {
            $zip->addFromString($n, $b);
        }
        $zip->close();

        return $path;
    }

    /**
     * A PLUT file (Appendix A). Block length includes its own 4 bytes. One 16-byte rectangle per character.
     *
     * @param  array<int, string>  $pages
     */
    public function plut(array $pages): string
    {
        $out = 'PLUT'.pack('vvV', 12, 3, 1000);
        $count = count($pages);
        foreach ($pages as $i => $text) {
            $chars = mb_strlen($text, 'UTF-8');
            $tlen = strlen($text);
            $body = pack('v', 38).pack('v', $i + 1).pack('VV', 0, 0).pack('VV', 595000, 842000).pack('v', 0)
                .pack('VVV', $chars, 0, $tlen)
                .str_repeat(pack('VVVV', 0, 0, 1000, 1000), $chars).$text;
            $blockLen = 4 + strlen($body);
            $pad = $blockLen % 2;
            $blockLen += $pad;
            $out .= pack('V', $i === $count - 1 ? 0xFFFFFFFF : $blockLen).$body.str_repeat("\0", $pad);
        }

        return $out;
    }

    /**
     * An "atext3" comment container as found in Kenya: a 132-byte header, UTF-16LE text ending in U+2029,
     * then formatting data. Text range is uint64@0x18 .. uint64@0x20.
     */
    public function commentContainer(string $text): string
    {
        $utf16 = mb_convert_encoding(str_replace("\n", "\u{2029}", $text)."\u{2029}", 'UTF-16LE', 'UTF-8');
        $start = 0x84;
        $end = $start + strlen($utf16);
        $header = hex2bin('9940a8ac067011499db364b9ab812ff1').pack('PPP', 112, $start, $end);
        $header .= pack('PPPPPPPP', $end + 8, $end + 12, $end + 12, $end + 16, $end + 56, $end + 60, $end + 64, $end + 68);
        $header = str_pad($header, $start, "\0");
        $trailer = str_repeat("\0", 8)."\x16\x01\0\0".str_repeat("\0", 56);

        return $header.$utf16.$trailer;
    }

    private function fakePdf(string $name): string
    {
        return "%PDF-1.4\n% fixture for {$name}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    }

    private function guid(): string
    {
        return strtoupper(sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(0, 0xFFFFFFFF), random_int(0, 0xFFFF), random_int(0, 0xFFF), random_int(0, 0xFFF), random_int(0, 0xFFFFFFFFFFFF)));
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
