<?php

use App\Imports\Atlasti\QuotationSlicer;

$pages = [1 => "Hello world\r\nSecond line", 2 => 'Middle page entirely.', 3 => 'Ünï😀code end', 4 => ''];

it('slices a single page quotation, 1-based and inclusive', function () use ($pages) {
    $s = new QuotationSlicer($pages);

    expect($s->slice(1, 1, 1, 5))->toBe('Hello')
        ->and($s->slice(1, 1, 7, 11))->toBe('world')
        ->and($s->slice(1, 1, 1, 1))->toBe('H')
        ->and($s->slice(1, 1, 1, mb_strlen($pages[1])))->toBe($pages[1]);
});

it('counts characters, not bytes, including characters outside the BMP', function () use ($pages) {
    $s = new QuotationSlicer($pages);

    expect($s->slice(3, 3, 1, 4))->toBe('Ünï😀')
        ->and($s->slice(3, 3, 5, 8))->toBe('code');
});

it('slices across two pages and across three or more', function () use ($pages) {
    $s = new QuotationSlicer($pages);

    expect($s->slice(1, 2, 12, 6))->toBe("\r\nSecond lineMiddle")
        ->and($s->slice(1, 3, 21, 3))->toBe('lineMiddle page entirely.Ünï');
});

it('refuses positions that do not fit the text', function (array $args, string $message) use ($pages) {
    expect(fn () => (new QuotationSlicer($pages))->slice(...$args))->toThrow(OutOfRangeException::class, $message);
})->with([
    'index past page end' => [[1, 1, 1, 999], 'outside page 1'],
    'start after end' => [[1, 1, 9, 3], 'outside page 1'],
    'page without text' => [[9, 9, 1, 2], 'page 9 has no text'],
    'end page missing' => [[1, 9, 1, 2], 'page 9 has no text'],
    'cross page start beyond page' => [[1, 2, 999, 3], 'outside pages 1-2'],
    'cross page end beyond page' => [[1, 2, 1, 999], 'outside pages 1-2'],
    'page zero' => [[0, 1, 1, 2], 'not valid'],
    'index zero' => [[1, 1, 0, 2], 'not valid'],
    'reversed pages' => [[2, 1, 1, 2], 'not valid'],
    'text on an empty page' => [[4, 4, 1, 1], 'outside page 4'],
]);

it('refuses a cross-page quotation over a page with no text', function () {
    $s = new QuotationSlicer([1 => 'abc', 3 => 'def']);

    expect(fn () => $s->slice(1, 3, 1, 2))->toThrow(OutOfRangeException::class, 'page 2 has no text');
});
