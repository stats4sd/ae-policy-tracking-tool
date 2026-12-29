<?php

use App\Imports\Atlasti\AtlastiProjectParser;
use App\Imports\Exceptions\UnsupportedSourceException;
use App\Imports\ProjectParserRegistry;
use Tests\Support\AtlasiProjectBuilder;

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/atlasti_*') ?: [] as $f) {
        @unlink($f);
    }
});

function parse(AtlasiProjectBuilder $b)
{
    return (new AtlastiProjectParser)->parse($b->write());
}

function sample(): AtlasiProjectBuilder
{
    return AtlasiProjectBuilder::make()
        ->document('Doc A', ['Hello world. First page.', 'Second page text.', 'Third page.'])
        ->document('Doc B', ['Only page.'])
        ->code('1.1_Integrate AE and RA', comment: 'About integration')
        ->code('APIIS 2_Programmatic')
        ->code('Unused')
        ->quotation('Doc A', 1, 1, 1, 5, codes: ['1.1_Integrate AE and RA'], comment: "Line one\nLine two")
        ->quotation('Doc A', 1, 3, 14, 5, codes: ['1.1_Integrate AE and RA', 'APIIS 2_Programmatic'])
        ->quotation('Doc A', 2, 2, 1, 6)                       // uncoded
        ->quotation('Doc B', 1, 1, 1, 4, codes: ['APIIS 2_Programmatic'])
        ->documentGroup('KEN_Acts', ['Doc A'])
        ->documentGroup('KEN_Policies', ['Doc A', 'Doc B'])
        ->codeGroup('APII Scores', ['APIIS 2_Programmatic']);
}

it('reads documents, codes, quotations and codings', function () {
    $p = parse(sample());

    expect($p->sourceFormat)->toBe('atlasti')
        ->and($p->sourceVersion)->toBe('26.0.102')
        ->and($p->name)->toBe('Test project')
        ->and($p->documents)->toHaveCount(2)
        ->and($p->codes)->toHaveCount(3)
        ->and($p->quotations)->toHaveCount(3)
        ->and($p->codings)->toHaveCount(4)
        ->and($p->uncodedQuotationCount)->toBe(1)
        ->and($p->unsupportedQuotations)->toBe([])
        ->and($p->warnings)->toBe([]);

    [$a, $b] = $p->documents;
    expect($a->name)->toBe('Doc A')->and($a->pageCount)->toBe(3)->and($a->groups)->toBe(['KEN_Acts', 'KEN_Policies'])
        ->and($b->groups)->toBe(['KEN_Policies'])
        ->and($a->contentHash)->toMatch('/^[0-9a-f]{64}$/')->and($a->contentHash)->not->toBe($b->contentHash)
        ->and($a->pages)->toBe([1 => 'Hello world. First page.', 2 => 'Second page text.', 3 => 'Third page.']);

    expect($p->codes[0]->description)->toBe('About integration')
        ->and($p->codes[1]->groups)->toBe(['APII Scores'])
        ->and($p->codes[2]->groups)->toBe([]);
});

it('recovers the text, comment, author, dates and source position of a quotation', function () {
    $p = parse(sample());
    [$q1, $q2, $q3] = $p->quotations;

    expect($q1->text)->toBe('Hello')->and($q1->comment)->toBe("Line one\nLine two")->and($q1->author)->toBe('Test Coder')
        ->and($q1->createdAt->format('c'))->toBe('2026-05-22T04:50:08+00:00')
        ->and($q1->sourcePosition)->toBe(['type' => 'pdfIndexLoc', 'sPage' => 1, 'ePage' => 1, 'sIndex' => 1, 'eIndex' => 5])
        ->and($q2->text)->toBe('First page.Second page text.Third')
        ->and($q2->spansPages())->toBeTrue()->and($q2->comment)->toBeNull()
        ->and($q3->text)->toBe('Only');
});

it('links each coding to the right code and quotation', function () {
    $p = parse(sample());
    $codeByName = collect($p->codes)->keyBy('name');
    $pairs = collect($p->codings)->map(fn ($c) => [$c->codeId, $c->quotationId]);

    expect($pairs->contains([$codeByName['APIIS 2_Programmatic']->sourceId, $p->quotations[1]->sourceGuid]))->toBeTrue()
        ->and($pairs->contains([$codeByName['Unused']->sourceId, $p->quotations[0]->sourceGuid]))->toBeFalse();
});

it('keeps a document with a PDF but no text layer, and one that is a duplicate', function () {
    $p = parse(AtlasiProjectBuilder::make()
        ->document('No text layer', [])
        ->document('Policy', ['Some text here.'])
        ->duplicateDocument('Policy_2009', 'Policy')
        ->code('C')
        ->quotation('Policy', 1, 1, 1, 4, codes: ['C'])
        ->quotation('Policy_2009', 1, 1, 6, 9, codes: ['C']));

    expect($p->documents)->toHaveCount(3)
        ->and($p->documents[0]->pageCount)->toBe(0)->and($p->documents[0]->pages)->toBe([])->and($p->documents[0]->isSupported())->toBeTrue()
        ->and($p->documents[1]->contentHash)->toBe($p->documents[2]->contentHash)
        ->and($p->documents[1]->sourceGuid)->not->toBe($p->documents[2]->sourceGuid)
        ->and(collect($p->quotations)->pluck('text')->all())->toBe(['Some', 'text']);
});

it('does not trust the md5 values in the project', function () {
    $p = parse(sample()->withWrongMd5());

    expect($p->documents)->toHaveCount(2)->and($p->warnings)->toBe([]);
});

it('reports coded quotations it cannot turn into text instead of failing', function () {
    $p = parse(AtlasiProjectBuilder::make()
        ->document('Doc', ['Short page.', '   ', 'Third.'])
        ->code('C')
        ->quotation('Doc', 1, 1, 1, 5, codes: ['C'])              // fine
        ->quotation('Doc', 1, 1, 1, 500, codes: ['C'])            // past end of page
        ->quotation('Doc', 5, 5, 1, 2, codes: ['C'])              // page does not exist
        ->quotation('Doc', 2, 2, 1, 3, codes: ['C'])              // whitespace only
        ->quotation('Doc', 1, 3, 1, 3, codes: ['C'])              // fine, cross page
        ->quotation('Doc', 1, 1, 500, 600));                      // uncoded and invalid: only counted

    expect($p->quotations)->toHaveCount(2)
        ->and($p->uncodedQuotationCount)->toBe(1)
        ->and(collect($p->unsupportedQuotations)->pluck('reason')->all())->toBe([
            'characters 1-500 are outside page 1',
            'page 5 has no text',
            'the quotation text is empty',
        ])
        ->and($p->unsupportedQuotations[0])->toHaveKeys(['ref', 'document', 'reason']);
});

it('marks a document unsupported when its PLUT is damaged, and lists its coded quotations', function () {
    $p = parse(AtlasiProjectBuilder::make()
        ->document('Good', ['Fine text.'])
        ->document('Broken', ['x'])
        ->rawPlut('Broken', 'PLUT'.pack('vvV', 12, 3, 1000).'garbage')
        ->code('C')
        ->quotation('Good', 1, 1, 1, 4, codes: ['C'])
        ->quotation('Broken', 1, 1, 1, 1, codes: ['C']));

    expect($p->documents[0]->isSupported())->toBeTrue()
        ->and($p->documents[1]->isSupported())->toBeFalse()
        ->and($p->documents[1]->unsupportedReason)->toContain('damaged')
        ->and($p->documents[1]->pages)->toBeNull()
        ->and($p->quotations)->toHaveCount(1)
        ->and($p->unsupportedQuotations)->toHaveCount(1)
        ->and($p->unsupportedQuotations[0]['reason'])->toContain('Broken');
});

it('fails the whole import for an unknown PLUT version', function () {
    $b = AtlasiProjectBuilder::make()->document('Doc', ['x'])->rawPlut('Doc', 'PLUT'.pack('vvV', 12, 9, 1000));

    expect(fn () => parse($b))->toThrow(UnsupportedSourceException::class, 'not supported');
});

it('rejects a project version outside 26.x', function (string $version) {
    $path = sample()->version($version)->write();
    $parser = new AtlastiProjectParser;

    expect($parser->supports($path))->toBeFalse()
        ->and(fn () => $parser->parse($path))->toThrow(UnsupportedSourceException::class, "\"{$version}\" is not supported. Supported: 26.x.");
})->with([
    'older major' => '25.0.102',
    'newer major' => '27.0.100',
    'major that starts with 26' => '260.0.1',
    'not a full version' => '26',
]);

it('accepts another 26.x version with a warning', function (string $version) {
    $path = sample()->version($version)->write();
    $parser = new AtlastiProjectParser;

    $project = $parser->parse($path);

    expect($parser->supports($path))->toBeTrue()
        ->and($project->sourceVersion)->toBe($version)
        ->and($project->quotations)->toHaveCount(3)
        ->and($project->warnings)->toHaveCount(1)
        ->and($project->warnings[0])->toContain("file version {$version}")->toContain('26.0.102');
})->with([
    'older patch' => '26.0.100',
    'newer patch' => '26.0.103',
    'newer minor' => '26.2.100',
]);

it('warns when the project was not saved by Atlas.ti for Windows', function (string $creator, string $shownAs) {
    $project = parse(sample()->creator($creator));

    expect($project->quotations)->toHaveCount(3)
        ->and($project->warnings)->toHaveCount(1)
        ->and($project->warnings[0])->toContain("saved by {$shownAs}");
})->with([
    'Mac' => ['ATLAS.ti for Mac', '"ATLAS.ti for Mac"'],
    'not stated' => ['', 'an unknown application'],
]);

it('stops when the project has no codes', function () {
    $builder = AtlasiProjectBuilder::make()->document('Doc', ['Some text.'])->quotation('Doc', 1, 1, 1, 4);

    expect(fn () => parse($builder))->toThrow(UnsupportedSourceException::class, 'no codes were found');
});

it('stops when no quotation has a code', function () {
    $builder = AtlasiProjectBuilder::make()->document('Doc', ['Some text.'])->code('C')->quotation('Doc', 1, 1, 1, 4);

    expect(fn () => parse($builder))->toThrow(UnsupportedSourceException::class, 'no coded quotations were found in the project (1 quotation(s) without a code)');
});

it('stops when none of the coded quotations can be read', function () {
    $builder = AtlasiProjectBuilder::make()->document('Doc', ['Some text.'])->code('C')->quotation('Doc', 1, 1, 1, 500, codes: ['C']);

    expect(fn () => parse($builder))->toThrow(UnsupportedSourceException::class, 'none of its 1 coded quotation(s) could be read');
});

it('names the version of an empty project only when it is newer than the tested one', function (string $version, bool $isNamed) {
    $path = AtlasiProjectBuilder::make()->version($version)->write();
    $message = '';

    try {
        (new AtlastiProjectParser)->parse($path);
    } catch (UnsupportedSourceException $exception) {
        $message = $exception->getMessage();
    }

    expect($message)->toContain('nothing to import')
        ->and(str_contains($message, "file version {$version}, which is newer than the tested version 26.0.102"))->toBe($isNamed);
})->with([
    'older' => ['26.0.99', false],
    'tested' => ['26.0.102', false],
    'newer patch' => ['26.0.103', true],
    'newer minor' => ['26.1.0', true],
]);

it('says false from supports() for files that are not projects, without throwing', function () {
    $txt = tempnam(sys_get_temp_dir(), 'atlasti_');
    file_put_contents($txt, 'hello');
    $parser = new AtlastiProjectParser;

    expect($parser->supports($txt))->toBeFalse()
        ->and($parser->supports('/no/such/file'))->toBeFalse()
        ->and($parser->supports(AtlasiProjectBuilder::make()->write()))->toBeTrue();
});

it('rejects an XML with an external entity and never reads the file', function () {
    $secret = tempnam(sys_get_temp_dir(), 'atlasti_');
    file_put_contents($secret, 'TOP-SECRET-CONTENT');
    $xml = '<?xml version="1.0"?><!DOCTYPE storedHU [<!ENTITY x SYSTEM "file://'.$secret.'">]><storedHU xmlns="'.AtlasiProjectBuilder::NS.'" version="26.0.102"><hermUnit guid="G" name="&x;"/></storedHU>';
    $path = AtlasiProjectBuilder::make()->xml($xml)->write();

    expect(fn () => (new AtlastiProjectParser)->parse($path))
        ->toThrow(UnsupportedSourceException::class, 'document type declaration');
});

it('rejects XML that is broken or belongs to another application', function () {
    expect(fn () => parse(AtlasiProjectBuilder::make()->xml('<storedHU')))->toThrow(UnsupportedSourceException::class, 'not valid XML')
        ->and(fn () => parse(AtlasiProjectBuilder::make()->xml('<other xmlns="urn:x"/>')))->toThrow(UnsupportedSourceException::class, 'not an Atlas.ti project');
});

it('never reads or stores the project password', function () {
    $p = parse(sample());

    expect(serialize($p))->not->toContain(AtlasiProjectBuilder::PROJECT_PASSWORD);
});

it('works without a byte order mark', function () {
    expect(parse(sample()->withoutBom())->documents)->toHaveCount(2);
});

it('skips codings that point at unknown codes and merges duplicates, with warnings', function () {
    $b = sample();
    $path = $b->write();
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = $zip->getFromName('project.aprx');
    preg_match('#<tagQuotLink [^>]*/>#', $xml, $m);
    $dup = $m[0];
    $bad = preg_replace('#source_guid="[^"]*"#', 'source_guid="NOPE"', $dup);
    $zip->addFromString('project.aprx', str_replace('</links>', $dup.$bad.'</links>', $xml));
    $zip->close();

    $p = (new AtlastiProjectParser)->parse($path);

    expect($p->codings)->toHaveCount(4)->and($p->warnings)->toHaveCount(2);
});

it('lists what it ignores, and unexpected archive entries', function () {
    $p = parse(sample()->extraEntry('wordlists/stoplists/A.xml', '<x/>'));

    expect($p->ignored)->toBe(['archive entries not used' => 1]);
});

it('opens the PDF of a document as a stream that outlives the archive', function () {
    $path = sample()->write();
    $parser = new AtlastiProjectParser;
    $project = $parser->parse($path);

    $stream = $parser->openDocument($path, $project->documents[0]);
    $bytes = stream_get_contents($stream);
    fclose($stream);

    expect($bytes)->toStartWith('%PDF-')->and(hash('sha256', $bytes))->toBe($project->documents[0]->contentHash);
});

it('is registered as the atlasti format', function () {
    expect(app(ProjectParserRegistry::class)->get('atlasti'))->toBeInstanceOf(AtlastiProjectParser::class);
});
