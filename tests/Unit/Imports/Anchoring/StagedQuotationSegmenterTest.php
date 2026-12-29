<?php

use App\Imports\Anchoring\StagedQuotationSegmenter;

describe('StagedQuotationSegmenter', function () {
    $pages = [1 => 'Alpha beta gamma delta', 2 => 'Middle page in full', 3 => 'Epsilon zeta eta theta'];

    it('gives one segment for a quotation on one page, with where the source put it', function () use ($pages) {
        $segments = (new StagedQuotationSegmenter)->cut(1, 1, 7, 10, 'beta', $pages);

        expect($segments)->toHaveCount(1)
            ->and($segments[0]->page)->toBe(1)
            ->and($segments[0]->text)->toBe('beta')
            ->and($segments[0]->expectedRatio)->toBe(6 / 22);
    });

    it('cuts a cross-page quotation into first, middle and last page', function () use ($pages) {
        $segments = (new StagedQuotationSegmenter)->cut(1, 3, 7, 12, 'ignored', $pages);

        expect(array_map(fn ($s) => [$s->page, $s->text], $segments))->toBe([
            [1, 'beta gamma delta'],
            [2, 'Middle page in full'],
            [3, 'Epsilon zeta'],
        ]);
    });

    it('falls back to one segment when the page texts or indexes are missing', function () use ($pages) {
        $noIndex = (new StagedQuotationSegmenter)->cut(1, 2, null, null, 'whole text', $pages);
        $noPage = (new StagedQuotationSegmenter)->cut(1, 5, 1, 4, 'whole text', $pages);

        expect($noIndex)->toHaveCount(1)->and($noIndex[0]->text)->toBe('whole text')
            ->and($noPage)->toHaveCount(1);
    });

    it('counts characters, not bytes, in non-English text', function () {
        $segments = (new StagedQuotationSegmenter)->cut(1, 2, 3, 2, 'x', [1 => 'été chaud', 2 => 'à la fin']);

        expect($segments[0]->text)->toBe('é chaud')->and($segments[1]->text)->toBe('à ');
    });
});
