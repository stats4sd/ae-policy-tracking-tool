<?php

use Tests\Support\AtlasiProjectBuilder;

/**
 * The builder is test infrastructure for the importer. These tests check it against an
 * independent reading of the format (the reference parser in the spec, Appendix A, and the
 * comment rule verified on the Kenya file), so the importer is not tested only against itself.
 */
function referencePlut(string $b): array
{
    expect(substr($b, 0, 4))->toBe('PLUT');
    $pos = 12;
    $pages = [];
    while ($pos < strlen($b)) {
        $h = unpack('Vblen/vhlen/vpage', substr($b, $pos, 8));
        $t = unpack('Vn/Va/Vtlen', substr($b, $pos + 26, 12));
        $start = $pos + $h['hlen'] + ($t['n'] + $t['a']) * 16;
        $pages[$h['page']] = substr($b, $start, $t['tlen']);
        if ($h['blen'] === 0xFFFFFFFF) {
            break;
        }
        $pos += $h['blen'];
    }

    return $pages;
}

function openFixture(string $path): ZipArchive
{
    $zip = new ZipArchive;
    expect($zip->open($path, ZipArchive::RDONLY))->toBeTrue();

    return $zip;
}

it('writes a PLUT that the reference parser reads back, including multibyte text', function () {
    $pages = ["One\r\nTwo", 'Ünïcödé — “quoted” 😀 end', 'x'];
    $builder = AtlasiProjectBuilder::make();

    expect(referencePlut($builder->plut($pages)))->toBe([1 => $pages[0], 2 => $pages[1], 3 => 'x']);
    expect(strlen($builder->plut([])))->toBe(12);
    expect(referencePlut($builder->plut([])))->toBe([]);
});

it('builds a zip with uppercase hex entry names and sizes that match the folder name', function () {
    $path = AtlasiProjectBuilder::make()->document('Doc A', ['Page one.', 'Page two.'])->write();
    $zip = openFixture($path);

    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    expect($names)->toContain('project.aprx');

    $pdf = collect($names)->first(fn ($n) => str_ends_with($n, '/content'));
    expect($pdf)->toMatch('#^contents/cnt_[0-9A-F]{32}_\d+/content$#');
    preg_match('#_(\d+)/content$#', $pdf, $m);
    expect($zip->statName($pdf)['size'])->toBe((int) $m[1]);
    expect(collect($names)->filter(fn ($n) => preg_match('#/a_[0-9A-F]{32}_\d+$#', $n))->count())->toBe(1);

    unlink($path);
});

it('links documents, media, attachments, quotations, codes and codings the way Kenya does', function () {
    $path = AtlasiProjectBuilder::make()
        ->document('Doc A', ['Page one text.', 'Page two text.'])
        ->code('1.1_Integrate AE and RA')
        ->code('APIIS 2_Programmatic')
        ->quotation('Doc A', 1, 2, 6, 4, codes: ['1.1_Integrate AE and RA', 'APIIS 2_Programmatic'], comment: "Line one\nLine two")
        ->quotation('Doc A', 1, 1, 1, 4)
        ->documentGroup('KEN_Acts', ['Doc A'])
        ->codeGroup('APII Scores', ['APIIS 2_Programmatic'])
        ->write();
    $zip = openFixture($path);

    $raw = $zip->getFromName('project.aprx');
    expect(substr($raw, 0, 3))->toBe("\xEF\xBB\xBF");

    $dom = new DOMDocument;
    $dom->loadXML($raw, LIBXML_NONET);
    $xp = new DOMXPath($dom);
    $xp->registerNamespace('a', AtlasiProjectBuilder::NS);

    expect($xp->query('//a:documents/a:document')->length)->toBe(1)
        ->and($xp->query('//a:documents/a:document/a:layer/a:quotation')->length)->toBe(2)
        ->and($xp->query('//a:tags/a:tag')->length)->toBe(2)
        ->and($xp->query('//a:links/a:tagQuotLink')->length)->toBe(2)
        ->and($xp->query('//a:groups/a:documentGroups/a:documentGroup/a:item')->length)->toBe(1)
        ->and($xp->query('//a:groups/a:tagGroups/a:tagGroup/a:item')->length)->toBe(1);

    // document -> medium -> content folder -> PLUT
    $doc = $xp->query('//a:document')->item(0);
    $medium = $xp->query('//a:medium[@guid="'.$doc->getAttribute('medium').'"]')->item(0);
    $cnt = $medium->getAttribute('content');
    $att = $xp->query('a:attachment', $medium)->item(0)->getAttribute('loc');
    expect(referencePlut($zip->getFromName("contents/{$cnt}/{$att}")))->toBe([1 => 'Page one text.', 2 => 'Page two text.']);

    // link direction: source is the code, target is the quotation
    $link = $xp->query('//a:tagQuotLink')->item(0);
    expect($xp->query('//a:tag[@guid="'.$link->getAttribute('source_guid').'"]')->length)->toBe(1)
        ->and($xp->query('//a:quotation[@guid="'.$link->getAttribute('target_guid').'"]')->length)->toBe(1);

    // comment rule: text from uint64@0x18 to uint64@0x20, UTF-16LE, ends with U+2029
    $comment = $xp->query('//a:quotation/a:comment')->item(0);
    $bytes = $zip->getFromName('contents/'.$comment->getAttribute('content').'/content');
    $start = unpack('P', substr($bytes, 0x18, 8))[1];
    $end = unpack('P', substr($bytes, 0x20, 8))[1];
    $text = mb_convert_encoding(substr($bytes, $start, $end - $start), 'UTF-8', 'UTF-16LE');
    expect($start)->toBe(132)
        ->and($text)->toBe("Line one\u{2029}Line two\u{2029}");

    unlink($path);
});

it('shares one PDF between a document and its duplicate', function () {
    $path = AtlasiProjectBuilder::make()
        ->document('Policy', ['Text.'])
        ->duplicateDocument('Policy_2009', 'Policy')
        ->write();
    $zip = openFixture($path);

    $dom = new DOMDocument;
    $dom->loadXML($zip->getFromName('project.aprx'), LIBXML_NONET);
    $xp = new DOMXPath($dom);
    $xp->registerNamespace('a', AtlasiProjectBuilder::NS);

    $docs = $xp->query('//a:document');
    expect($docs->length)->toBe(2)
        ->and($docs->item(0)->getAttribute('medium'))->toBe($docs->item(1)->getAttribute('medium'))
        ->and($docs->item(0)->getAttribute('guid'))->not->toBe($docs->item(1)->getAttribute('guid'))
        ->and($xp->query('//a:media/a:medium')->length)->toBe(1);

    unlink($path);
});

it('keeps the project password only on the project element, and can write wrong md5 values', function () {
    $path = AtlasiProjectBuilder::make()->document('Doc A', ['Text.'])->withWrongMd5()->write();
    $zip = openFixture($path);
    $raw = $zip->getFromName('project.aprx');

    expect(substr_count($raw, AtlasiProjectBuilder::PROJECT_PASSWORD))->toBe(1)
        ->and($raw)->toContain('<hermUnit');

    $dom = new DOMDocument;
    $dom->loadXML($raw, LIBXML_NONET);
    $xp = new DOMXPath($dom);
    $xp->registerNamespace('a', AtlasiProjectBuilder::NS);
    $content = $xp->query('//a:content[@type="pdf"]')->item(0);
    $bytes = $zip->getFromName('contents/'.$content->getAttribute('id').'/content');
    expect(md5($bytes))->not->toBe(strtolower($content->getAttribute('md5')))
        ->and((int) $content->getAttribute('size'))->toBe(strlen($bytes));

    unlink($path);
});

it('writes a document with a zero page PLUT', function () {
    $path = AtlasiProjectBuilder::make()->document('No text layer', [])->write();
    $zip = openFixture($path);
    $plut = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->first(fn ($n) => preg_match('#/a_#', $n));

    expect(strlen($zip->getFromName($plut)))->toBe(12);
    unlink($path);
});
