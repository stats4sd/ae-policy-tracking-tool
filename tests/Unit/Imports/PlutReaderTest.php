<?php

use App\Imports\Atlasti\PlutReader;
use App\Imports\Exceptions\UnsupportedSourceException;
use Tests\Support\AtlasiProjectBuilder;

function plutOf(array $pages): string
{
    return AtlasiProjectBuilder::make()->plut($pages);
}

it('reads the pages of a PLUT file', function () {
    $r = (new PlutReader)->read(plutOf(["One\r\nTwo", 'Ünï “q” 😀', 'x']));

    expect($r->pages)->toBe([1 => "One\r\nTwo", 2 => 'Ünï “q” 😀', 3 => 'x'])->and($r->warnings)->toBe([]);
});

it('reads a file with no pages (document without a text layer)', function () {
    expect((new PlutReader)->read(plutOf([]))->pages)->toBe([]);
});

it('reads a page with empty text and pages whose block needs a padding byte', function () {
    $r = (new PlutReader)->read(plutOf(['', 'a', 'ab', 'abc']));

    expect($r->pages)->toBe([1 => '', 2 => 'a', 3 => 'ab', 4 => 'abc']);
});

it('reads a file whose last block has no -1 marker, as the reference parser does', function () {
    $bytes = plutOf(['aa', 'bb']);
    // turn the -1 of the last block into its real length
    $second = 12 + 4 + 38 - 4 + 2 * 16 + 2; // block 1 length
    $bytes = substr($bytes, 0, $second).pack('V', 4 + 34 + 32 + 2).substr($bytes, $second + 4);

    expect((new PlutReader)->read($bytes)->pages)->toBe([1 => 'aa', 2 => 'bb']);
});

it('rejects damaged files with a readable message', function (string $bytes, string $message) {
    expect(fn () => (new PlutReader)->read($bytes))->toThrow(UnsupportedSourceException::class, $message);
})->with([
    'empty' => ['', 'no valid header'],
    'wrong magic' => ['NOPE'.str_repeat("\0", 40), 'no valid header'],
    'too short for header' => ['PLUT', 'no valid header'],
]);

it('rejects an unsupported PLUT version', function () {
    $bytes = 'PLUT'.pack('vvV', 12, 4, 1000);

    expect(fn () => (new PlutReader)->read($bytes))->toThrow(UnsupportedSourceException::class, 'not supported');
    expect(fn () => (new PlutReader)->read('PLUT'.pack('vvV', 12, 3, 72)))->toThrow(UnsupportedSourceException::class, 'not supported');
});

it('rejects truncated, overrunning and inconsistent blocks', function (callable $mutate, string $message) {
    $bytes = $mutate(plutOf(['first page', 'second page', 'third']));

    expect(fn () => (new PlutReader)->read($bytes))->toThrow(UnsupportedSourceException::class, $message);
})->with([
    'cut inside block header' => [fn ($b) => substr($b, 0, 12 + 20), 'cut off'],
    'cut inside text of last page' => [fn ($b) => substr($b, 0, -3), 'past the end'],
    'block length beyond file' => [fn ($b) => substr($b, 0, 12).pack('V', 9_000_000).substr($b, 16), 'past the end'],
    'block length smaller than header' => [fn ($b) => substr($b, 0, 12).pack('V', 10).substr($b, 16), 'past the end'],
    'text length beyond block' => [fn ($b) => substr($b, 0, 12 + 34).pack('V', 5000).substr($b, 12 + 38), 'past the end'],
    'wrong header length' => [fn ($b) => substr($b, 0, 16).pack('v', 40).substr($b, 18), 'header length'],
    'huge rectangle count' => [fn ($b) => substr($b, 0, 12 + 26).pack('V', 4_000_000_000).substr($b, 12 + 30), 'past the end'],
    'page number repeated' => [fn ($b) => substr($b, 0, 12 + 6).pack('v', 2).substr($b, 12 + 8), 'not increasing'],
    'page number zero' => [fn ($b) => substr($b, 0, 12 + 6).pack('v', 0).substr($b, 12 + 8), 'not increasing'],
    'data after last page' => [fn ($b) => $b.'junk', 'after its last page'],
]);

it('rejects text that is not valid UTF-8', function () {
    $bytes = plutOf(['abcd']);
    $bytes = substr($bytes, 0, -4)."\xC3\x28\xFF\xFE";

    expect(fn () => (new PlutReader)->read($bytes))->toThrow(UnsupportedSourceException::class, 'not valid UTF-8');
});

it('warns once, not an error, when rectangle counts do not match the text length', function () {
    // two pages, each with 0 rectangles for 2 characters
    $page = fn (int $n, bool $last) => pack('V', $last ? 0xFFFFFFFF : 4 + 34 + 2).pack('vv', 38, $n).pack('VVVV', 0, 0, 0, 0).pack('v', 0).pack('VVV', 0, 0, 2).'ab';
    $bytes = 'PLUT'.pack('vvV', 12, 3, 1000).$page(1, false).$page(2, true);

    $r = (new PlutReader)->read($bytes);

    expect($r->pages)->toBe([1 => 'ab', 2 => 'ab'])->and($r->warnings)->toHaveCount(1);
});

it('rejects a page that claims more rectangles than the data holds', function () {
    $bytes = plutOf(['abc', 'def']);
    $bytes = substr($bytes, 0, 12 + 26).pack('V', 7).substr($bytes, 12 + 30);

    expect(fn () => (new PlutReader)->read($bytes))->toThrow(UnsupportedSourceException::class);
});
