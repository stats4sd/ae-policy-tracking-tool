<?php

use App\Imports\Anchoring\AnchorTier;
use App\Imports\Anchoring\NormalisedText;
use App\Imports\Anchoring\QuotationAnchorer;
use App\Imports\Anchoring\TextSegment;

function anchorer(): QuotationAnchorer
{
    return new QuotationAnchorer;
}

const PAGE_ONE = "# Agroecology strategy\n\nThe **Government** shall promote agroecological practices, including *crop rotation*, intercropping and the use of organic inputs, in all counties.\n\nFarmers will receive training on soil health and water management every year.";

describe('NormalisedText', function () {
    it('keeps letters and digits in lower case and remembers where they were', function () {
        $n = NormalisedText::from('A-b **C** 12');

        expect($n->text)->toBe('abc12')
            ->and($n->starts)->toBe([0, 2, 6, 10, 11])
            ->and($n->ends)->toBe([1, 3, 7, 11, 12]);
    });

    it('folds ligatures and accents', function () {
        expect(NormalisedText::from('ﬁnancé')->text)->toBe('finance');
    });

    it('counts offsets in UTF-16 units, so a character outside the BMP takes two', function () {
        $n = NormalisedText::from('😀ab');

        expect($n->starts)->toBe([2, 3])->and($n->rawLength)->toBe(4);
    });

    it('finds every place a needle occurs', function () {
        expect(NormalisedText::from('abc abc ab')->find('abc'))->toBe([0, 3]);
    });
});

describe('anchoring a quotation on one page', function () {
    it('finds an exact match and returns raw offsets that cover the text', function () {
        $quote = 'The Government shall promote agroecological practices, including crop rotation, intercropping';
        $result = anchorer()->anchor([new TextSegment(1, $quote)], [1 => PAGE_ONE]);

        expect($result->tier)->toBe(AnchorTier::Exact)
            ->and($result->flags())->toBe([])
            ->and(mb_substr(PAGE_ONE, $result->startOffset, $result->endOffset - $result->startOffset))
            ->toBe('The **Government** shall promote agroecological practices, including *crop rotation*, intercropping');
    });

    it('ignores line breaks and hyphenation marks of the source', function () {
        $quote = "The Government shall promote\r\nagroecological practices, including\r\ncrop rotation";
        $result = anchorer()->anchor([new TextSegment(1, $quote)], [1 => PAGE_ONE]);

        expect($result->tier)->toBe(AnchorTier::Exact);
    });

    it('picks the occurrence closest to where the source put it', function () {
        $page = "Repeated sentence about farmers and markets here.\n\nOther text in the middle of the page that is long enough.\n\nRepeated sentence about farmers and markets here.";
        $quote = 'Repeated sentence about farmers and markets here.';

        $top = anchorer()->anchor([new TextSegment(1, $quote, 0.0)], [1 => $page]);
        $bottom = anchorer()->anchor([new TextSegment(1, $quote, 0.95)], [1 => $page]);

        expect($top->startOffset)->toBe(0)->and($bottom->startOffset)->toBeGreaterThan(80);
    });

    it('matches line by line when the page differs between lines, and grades it high', function () {
        // A line of the source has extra text in the platform's page, so the whole text is not found.
        $page = "Intro text that is not part of the quotation at all.\n\nFarmers will receive training on soil health. [inserted note]\nand water management every year in every county.\n\nOutro.";
        $quote = "Farmers will receive training on soil health.\r\nand water management every year in every county.";
        $result = anchorer()->anchor([new TextSegment(1, $quote)], [1 => $page]);

        expect($result->tier)->toBe(AnchorTier::High)
            ->and(mb_substr($page, $result->startOffset, 7))->toBe('Farmers')
            ->and(mb_substr($page, 0, $result->endOffset))->toEndWith('every county');
    });

    it('is approximate when about half of the text is found', function () {
        $page = "Some other things.\n\nThe government shall promote agroecological practices in all of the counties of the country.\n\nMore.";
        $quote = "The government shall promote agroecological practices in all of the counties of the country.\r\nCompletely different words appear here that the page does not have at all, sorry.";
        $result = anchorer()->anchor([new TextSegment(1, $quote)], [1 => $page]);

        expect($result->tier)->toBe(AnchorTier::Approximate)->and($result->flags())->toBe(['anchor_approximate']);
    });

    it('is page only, with no highlight, when nothing is found', function () {
        $result = anchorer()->anchor([new TextSegment(1, 'Nothing like this exists anywhere on the platform page.')], [1 => PAGE_ONE]);

        expect($result->tier)->toBe(AnchorTier::PageOnly)
            ->and([$result->startOffset, $result->endOffset])->toBe([0, 0])
            ->and($result->flags())->toBe(['anchor_page_only']);
    });

    it('is page only when the platform has no content for the page', function () {
        $result = anchorer()->anchor([new TextSegment(3, 'Some quotation text that needs a page.')], [1 => PAGE_ONE]);

        expect($result->tier)->toBe(AnchorTier::PageOnly);
    });

    it('returns offsets in UTF-16 units after an emoji', function () {
        $page = '😀 Start. The farmers need seeds and tools this year.';
        $result = anchorer()->anchor([new TextSegment(1, 'The farmers need seeds and tools this year.')], [1 => $page]);

        // "😀 Start. " is 2 + 1 + 6 + 1 = 10 UTF-16 units but 9 characters.
        expect($result->startOffset)->toBe(10);
    });
});

describe('anchoring a quotation across pages', function () {
    $pages = [
        1 => "Page one heading.\n\nThe tail of the first page says that farmers need seeds.",
        2 => 'The whole middle page is part of the quotation and is not matched.',
        3 => "The start of the third page says markets must be open.\n\nUnrelated text that follows on page three.",
    ];

    it('takes the start from the first page and the end from the last', function () use ($pages) {
        $result = anchorer()->anchor([
            new TextSegment(1, 'The tail of the first page says that farmers need seeds.'),
            new TextSegment(2, 'The whole middle page is part of the quotation and is not matched.'),
            new TextSegment(3, 'The start of the third page says markets must be open.'),
        ], $pages);

        expect($result->tier)->toBe(AnchorTier::Exact)
            ->and(mb_substr($pages[1], $result->startOffset))->toStartWith('The tail')
            ->and(mb_substr($pages[3], 0, $result->endOffset))->toEndWith('must be open');
    });

    it('drops a short last segment that is not found (a running footer) without a flag', function () use ($pages) {
        $result = anchorer()->anchor([
            new TextSegment(1, 'The tail of the first page says that farmers need seeds.'),
            new TextSegment(2, 'Page 12 of 40'),
        ], $pages);

        expect($result->tier)->toBe(AnchorTier::Exact)
            ->and($result->flags())->toBe([])
            ->and($result->endOffset)->toBe(0)
            ->and($result->segments[1]['dropped'])->toBeTrue();
    });

    it('drops a short first segment and starts at the end of the first page', function () use ($pages) {
        $result = anchorer()->anchor([
            new TextSegment(1, '7'),
            new TextSegment(2, 'The whole middle page is part of the quotation and is not matched.'),
        ], $pages);

        expect($result->tier)->toBe(AnchorTier::Exact)->and($result->startOffset)->toBe(mb_strlen($pages[1]));
    });

    it('weakens the tier when a long edge segment is not found', function () use ($pages) {
        $result = anchorer()->anchor([
            new TextSegment(1, 'The tail of the first page says that farmers need seeds.'),
            new TextSegment(3, str_repeat('Words that never occur on the third page of this document. ', 3)),
        ], $pages);

        expect($result->tier)->toBe(AnchorTier::Approximate);
    });

    it('is page only when neither end can be found', function () use ($pages) {
        $result = anchorer()->anchor([
            new TextSegment(1, '7'),
            new TextSegment(3, '8'),
        ], $pages);

        expect($result->tier)->toBe(AnchorTier::PageOnly)->and([$result->startOffset, $result->endOffset])->toBe([0, 0]);
    });
});

describe('a short segment on the edge of a cross-page quotation', function () {
    $first = 'Clause one ends here and the page goes on with more words about marketing agents and their duties to growers in all of the coffee growing counties of the country.';
    $second = "## Section 2\n\nA subsidiary heading. The power of the board to act and the money it holds are described below, with a long text that goes on and on about coffee.\n\n".str_repeat('More text about the sector and its rules. ', 30)."\n\nThe CAP. mark appears here, far down the page, in the middle of a sentence.";

    it('is not placed on a coincidental match far from the top of the last page', function () use ($first, $second) {
        // Atlas read the running header "CAP." at the top of page 2. The platform leaves headers out.
        $result = anchorer()->anchor([new TextSegment(1, $first), new TextSegment(2, 'CAP.')], [1 => $first, 2 => $second]);

        expect($result->tier)->toBe(AnchorTier::Exact)
            ->and($result->endOffset)->toBe(0)
            ->and($result->segments[1]['dropped'])->toBeTrue();
    });

    it('is not placed far from the bottom of the first page either', function () {
        $page = "The word coffee appears here, early on the page.\n\n".str_repeat('Plenty of other text that fills the page. ', 40);
        $result = anchorer()->anchor([new TextSegment(1, 'coffee'), new TextSegment(2, 'Start of page two with enough words to be found at the top of it, here.')], [1 => $page, 2 => 'Start of page two with enough words to be found at the top of it, here. And more.']);

        expect($result->startOffset)->toBe(mb_strlen($page))->and($result->segments[0]['dropped'])->toBeTrue();
    });

    it('still accepts a match at the top of the last page, behind a heading', function () use ($first, $second) {
        $result = anchorer()->anchor([new TextSegment(1, $first), new TextSegment(2, 'A subsidiary heading.')], [1 => $first, 2 => $second]);

        expect($result->endOffset)->toBeGreaterThan(0)->and(mb_substr($second, 0, $result->endOffset))->toEndWith('A subsidiary heading');
    });
});
