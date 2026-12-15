<?php

use App\Imports\Atlasti\AtlastiProjectParser;
use App\Imports\Atlasti\CommentDecoder;
use App\Imports\Atlasti\PlutReader;
use App\Imports\Exceptions\UnsupportedSourceException;
use Tests\Support\AtlasiProjectBuilder;

/**
 * Damaged or hostile input must end in a readable UnsupportedSourceException (or a safe result), never a PHP
 * warning, TypeError or out-of-range read. Laravel turns PHP warnings into exceptions, so any slip fails here.
 * Mutations come from a seeded generator, so a failure can be reproduced.
 */
function mutate(string $bytes, int $seed, int $changes = 3): string
{
    mt_srand($seed);
    for ($i = 0; $i < $changes && $bytes !== ''; $i++) {
        $pos = mt_rand(0, strlen($bytes) - 1);
        $bytes[$pos] = chr(mt_rand(0, 255));
    }

    return $bytes;
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/atlasti_*') ?: [] as $f) {
        @unlink($f);
    }
});

it('reads a PLUT cut at any length either completely or with a readable error', function () {
    $plut = AtlasiProjectBuilder::make()->plut(['First page text.', 'Ünï “two”', '', 'Last']);

    for ($len = 0; $len <= strlen($plut); $len++) {
        try {
            (new PlutReader)->read(substr($plut, 0, $len));
        } catch (UnsupportedSourceException) {
            // expected for a cut file
        }
    }
    expect(true)->toBeTrue();
});

it('reads a PLUT with random damaged bytes without any other kind of error', function () {
    $plut = AtlasiProjectBuilder::make()->plut(['First page text.', 'Ünï “two”', 'Third page here', 'Last']);
    $ok = 0;
    $rejected = 0;

    for ($seed = 1; $seed <= 1500; $seed++) {
        try {
            (new PlutReader)->read(mutate($plut, $seed, 1 + $seed % 4));
            $ok++;
        } catch (UnsupportedSourceException) {
            $rejected++;
        }
    }
    expect($ok + $rejected)->toBe(1500)->and($rejected)->toBeGreaterThan(0);
});

it('decodes a comment cut at any length or damaged, as text or null', function () {
    $c = AtlasiProjectBuilder::make()->commentContainer("Some comment text\nwith two paragraphs ü 😀");

    for ($len = 0; $len <= strlen($c); $len++) {
        $r = (new CommentDecoder)->decode(substr($c, 0, $len));
        expect($r === null || is_string($r))->toBeTrue();
    }
    for ($seed = 1; $seed <= 1500; $seed++) {
        $r = (new CommentDecoder)->decode(mutate($c, $seed, 1 + $seed % 4));
        expect($r === null || (is_string($r) && mb_check_encoding($r, 'UTF-8')))->toBeTrue();
    }
});

it('reads a project whose XML is damaged either fully or with a readable error', function () {
    $good = AtlasiProjectBuilder::make()
        ->document('Doc A', ['Hello world. First page.', 'Second page.'])
        ->code('1.1_Integrate AE and RA', comment: 'A comment')
        ->quotation('Doc A', 1, 2, 3, 4, codes: ['1.1_Integrate AE and RA'], comment: 'Another')
        ->documentGroup('G', ['Doc A'])
        ->codeGroup('CG', ['1.1_Integrate AE and RA'])
        ->write();

    $zip = new ZipArchive;
    $zip->open($good);
    $xml = $zip->getFromName('project.aprx');
    $zip->close();

    $parser = new AtlastiProjectParser;
    $results = ['ok' => 0, 'rejected' => 0];
    for ($seed = 1; $seed <= 400; $seed++) {
        $copy = tempnam(sys_get_temp_dir(), 'atlasti_').'.atlasti';
        copy($good, $copy);
        $z = new ZipArchive;
        $z->open($copy);
        $z->addFromString('project.aprx', mutate($xml, $seed, 1 + $seed % 3));
        $z->close();

        try {
            $parser->parse($copy);
            $results['ok']++;
        } catch (UnsupportedSourceException) {
            $results['rejected']++;
        } catch (LogicException $e) {
            // A consistent-looking XML that breaks the project's own rules (for example two codes with one id)
            // is caught by the project object. That is a rejection too, but it should say what is wrong.
            expect($e->getMessage())->not->toBe('');
            $results['rejected']++;
        }
        unlink($copy);
    }
    expect($results['ok'] + $results['rejected'])->toBe(400)->and($results['rejected'])->toBeGreaterThan(20)->and($results['ok'])->toBeGreaterThan(20);
});

it('rejects a truncated archive', function () {
    $good = AtlasiProjectBuilder::make()->document('Doc A', ['Text.'])->write();
    $bytes = file_get_contents($good);

    foreach ([10, 100, intdiv(strlen($bytes), 2), strlen($bytes) - 5] as $len) {
        $cut = tempnam(sys_get_temp_dir(), 'atlasti_').'.atlasti';
        file_put_contents($cut, substr($bytes, 0, $len));
        expect(fn () => (new AtlastiProjectParser)->parse($cut))->toThrow(UnsupportedSourceException::class);
    }
});
