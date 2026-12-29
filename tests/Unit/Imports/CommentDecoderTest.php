<?php

use App\Imports\Atlasti\CommentDecoder;
use Tests\Support\AtlasiProjectBuilder;

it('decodes a comment container and ignores the formatting data after the text', function () {
    $bytes = AtlasiProjectBuilder::make()->commentContainer('Coffee act: “limits” producers 😀');

    expect((new CommentDecoder)->decode($bytes))->toBe('Coffee act: “limits” producers 😀');
});

it('turns inner paragraph separators into new lines and drops only the final one', function () {
    $bytes = AtlasiProjectBuilder::make()->commentContainer("First\nSecond");

    expect((new CommentDecoder)->decode($bytes))->toBe("First\nSecond");
});

it('decodes an empty comment', function () {
    $b = AtlasiProjectBuilder::make();
    // text is just the terminator
    expect((new CommentDecoder)->decode($b->commentContainer('')))->toBe('');
});

it('returns null for anything that is not a comment container', function (string $bytes) {
    expect((new CommentDecoder)->decode($bytes))->toBeNull();
})->with([
    'empty' => [''],
    'short' => [str_repeat('a', 100)],
    'wrong magic' => [str_repeat("\0", 200)],
]);

it('returns null when the text range is invalid', function (callable $mutate) {
    $bytes = $mutate(AtlasiProjectBuilder::make()->commentContainer('Some text'));

    expect((new CommentDecoder)->decode($bytes))->toBeNull();
})->with([
    'end beyond data' => [fn ($b) => substr($b, 0, 0x20).pack('P', 99999).substr($b, 0x28)],
    'end before start' => [fn ($b) => substr($b, 0, 0x20).pack('P', 100).substr($b, 0x28)],
    'odd length' => [fn ($b) => substr($b, 0, 0x20).pack('P', 0x84 + 5).substr($b, 0x28)],
    'start inside header' => [fn ($b) => substr($b, 0, 0x18).pack('P', 16).substr($b, 0x20)],
    'unpaired surrogate' => [fn ($b) => substr($b, 0, 0x84)."\x00\xD8\x41\x00".substr($b, 0x88)],
]);
