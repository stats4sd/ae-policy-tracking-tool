<?php

use App\Imports\Atlasti\ProjectArchive;
use App\Imports\Exceptions\UnsupportedSourceException;
use Tests\Support\AtlasiProjectBuilder;

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/atlasti_*') ?: [] as $f) {
        @unlink($f);
    }
});

it('opens a project and exposes entries by name', function () {
    $path = AtlasiProjectBuilder::make()->document('Doc A', ['Page one.'])->write();
    $a = ProjectArchive::open($path);

    expect($a->has('project.aprx'))->toBeTrue()
        ->and(substr($a->read('project.aprx'), 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($a->unexpectedEntries())->toBe([]);

    $zip = new ZipArchive;
    $zip->open($path);
    $pdf = $plut = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        str_ends_with($n, '/content') && $pdf = $n;
        preg_match('#/a_#', $n) && $plut = $n;
    }
    [, $folder, $file] = explode('/', $pdf);
    expect($a->locate($folder, 'content'))->toBe($pdf)
        ->and($a->locate($folder, basename($plut)))->toBe($plut)
        ->and($a->size($pdf))->toBe(strlen($a->read($pdf)))
        ->and($a->head($pdf, 5))->toBe('%PDF-');

    $s = $a->stream($pdf);
    expect(fread($s, 4))->toBe('%PDF');
    fclose($s);
});

it('matches hex digits in entry names case-insensitively', function () {
    $path = AtlasiProjectBuilder::make()->extraEntry('contents/cnt_'.str_repeat('a', 32).'_5/content', 'hello')->write();
    $a = ProjectArchive::open($path);

    expect($a->unexpectedEntries())->toBe([])
        ->and($a->locate('cnt_'.str_repeat('A', 32).'_5', 'content'))->toBeNull()   // exact entry name is lowercase here
        ->and($a->locate('cnt_'.str_repeat('a', 32).'_5', 'content'))->toBe('contents/cnt_'.str_repeat('a', 32).'_5/content');
});

it('ignores unexpected entries and never reads them', function () {
    $path = AtlasiProjectBuilder::make()->extraEntry('wordlists/stoplists/X.xml', '<x/>')->extraEntry('readme.txt', 'hi')->write();
    $a = ProjectArchive::open($path);

    expect($a->unexpectedEntries())->toEqualCanonicalizing(['wordlists/stoplists/X.xml', 'readme.txt']);
});

it('refuses file names taken from the XML that do not match the expected patterns', function (string $folder, string $file) {
    $a = ProjectArchive::open(AtlasiProjectBuilder::make()->write());

    expect($a->locate($folder, $file))->toBeNull();
})->with([
    'traversal' => ['../..', 'content'],
    'path in folder' => ['cnt_'.str_repeat('A', 32).'_1/../../project.aprx', 'content'],
    'not a cnt id' => ['project.aprx', 'content'],
    'odd file' => ['cnt_'.str_repeat('A', 32).'_1', '../project.aprx'],
    'short md5' => ['cnt_ABC_1', 'content'],
]);

it('rejects unsafe entry names', function (string $name) {
    $path = AtlasiProjectBuilder::make()->extraEntry($name, 'x')->write();

    expect(fn () => ProjectArchive::open($path))->toThrow(UnsupportedSourceException::class, 'unsafe entry name');
})->with([
    'parent directory' => ['../evil.txt'],
    'nested parent' => ['contents/../../evil'],
    'absolute' => ['/etc/passwd'],
    'backslash' => ['contents\\evil'],
    'drive letter' => ['C:evil.txt'],
    'dot segment' => ['./x'],
]);

it('rejects duplicate entry names', function () {
    $path = tempnam(sys_get_temp_dir(), 'atlasti_').'.atlasti';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('project.aprx', '<a/>');
    $zip->addFromString('contents/zzzzzzz', 'one');
    $zip->addFromString('contents/yyyyyyy', 'two');
    $zip->close();
    file_put_contents($path, str_replace('yyyyyyy', 'zzzzzzz', file_get_contents($path)));

    expect(fn () => ProjectArchive::open($path))->toThrow(UnsupportedSourceException::class, 'appears twice');
});

it('rejects files that are not projects', function () {
    $notZip = tempnam(sys_get_temp_dir(), 'atlasti_');
    file_put_contents($notZip, 'plain text');
    $noProject = tempnam(sys_get_temp_dir(), 'atlasti_').'.zip';
    $zip = new ZipArchive;
    $zip->open($noProject, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('other.txt', 'x');
    $zip->close();

    expect(fn () => ProjectArchive::open($notZip))->toThrow(UnsupportedSourceException::class, 'not a zip')
        ->and(fn () => ProjectArchive::open($noProject))->toThrow(UnsupportedSourceException::class, 'no project.aprx')
        ->and(fn () => ProjectArchive::open('/nonexistent/file.atlasti'))->toThrow(UnsupportedSourceException::class, 'cannot be read');
});

it('enforces size limits', function (array $limits, string $message) {
    $path = AtlasiProjectBuilder::make()->document('Doc A', ['Page one.'])->write();

    expect(fn () => ProjectArchive::open($path, $limits))->toThrow(UnsupportedSourceException::class, $message);
})->with([
    'too many entries' => [['maxEntries' => 2], 'entries'],
    'entry too large' => [['maxEntryBytes' => 10], 'too large'],
    'project too large' => [['maxProjectBytes' => 10], 'too large'],
    'total too large' => [['maxTotalBytes' => 10], 'too large when unpacked'],
]);

it('rejects an implausible compression ratio', function () {
    $path = AtlasiProjectBuilder::make()->extraEntry('contents/bomb', str_repeat("\0", 3_000_000))->write();

    expect(fn () => ProjectArchive::open($path, ['maxRatio' => 50]))->toThrow(UnsupportedSourceException::class, 'compression ratio');
});

it('rejects an encrypted entry', function () {
    $path = tempnam(sys_get_temp_dir(), 'atlasti_').'.atlasti';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('project.aprx', '<a/>');
    if (! $zip->setEncryptionName('project.aprx', ZipArchive::EM_AES_256, 'secret')) {
        $this->markTestSkipped('This libzip build cannot write encrypted entries.');
    }
    $zip->close();

    expect(fn () => ProjectArchive::open($path))->toThrow(UnsupportedSourceException::class, 'encrypted');
});

it('fails with a clear message when asked for a missing entry', function () {
    $a = ProjectArchive::open(AtlasiProjectBuilder::make()->write());

    expect(fn () => $a->read('contents/nope'))->toThrow(UnsupportedSourceException::class, 'is missing');
});
