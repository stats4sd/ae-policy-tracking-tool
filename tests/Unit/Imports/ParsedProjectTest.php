<?php

use App\Imports\Data\ParsedCode;
use App\Imports\Data\ParsedCoding;
use App\Imports\Data\ParsedDocument;
use App\Imports\Data\ParsedProject;
use App\Imports\Data\ParsedQuotation;

function doc(string $ref = 'd1', string $guid = 'G1'): ParsedDocument
{
    return new ParsedDocument($ref, $guid, 'Doc', [], 2, hash('sha256', $ref), ['a', 'b']);
}

function quot(string $ref = 'd1:1', string $guid = 'Q1', string $docRef = 'd1', int $sp = 1, int $ep = 1, ?int $si = 1, ?int $ei = 5): ParsedQuotation
{
    return new ParsedQuotation($ref, $guid, $docRef, $sp, $ep, $si, $ei, 'text');
}

function project(array $documents, array $codes, array $quotations, array $codings): ParsedProject
{
    return new ParsedProject('test', 'P1', '1', 'Project', $documents, $codes, $quotations, $codings);
}

it('accepts a consistent project', function () {
    $p = project([doc()], [new ParsedCode('C1', 'Code')], [quot()], [new ParsedCoding('C1', 'Q1')]);

    expect($p->documents)->toHaveCount(1)->and($p->quotations[0]->spansPages())->toBeFalse();
});

it('accepts an empty project and a document without pages', function () {
    expect(project([], [], [], [])->documents)->toBe([]);
    expect((new ParsedDocument('d', 'g', 'n', [], 0, 'h', []))->isSupported())->toBeTrue();
    expect((new ParsedDocument('d', 'g', 'n', [], 0, 'h', null, 'Not a PDF'))->isSupported())->toBeFalse();
});

it('rejects inconsistent projects', function (array $args, string $message) {
    expect(fn () => project(...$args))->toThrow(LogicException::class, $message);
})->with([
    'duplicate document ref' => [fn () => [[doc('d1', 'G1'), doc('d1', 'G2')], [], [], []], 'Duplicate document reference'],
    'duplicate document id' => [fn () => [[doc('d1', 'G1'), doc('d2', 'G1')], [], [], []], 'Duplicate document id'],
    'duplicate code id' => [fn () => [[], [new ParsedCode('C1', 'A'), new ParsedCode('C1', 'B')], [], []], 'Duplicate code id'],
    'quotation with unknown document' => [fn () => [[doc()], [new ParsedCode('C1', 'A')], [quot(docRef: 'nope')], [new ParsedCoding('C1', 'Q1')]], 'unknown document'],
    'coding with unknown code' => [fn () => [[doc()], [], [quot()], [new ParsedCoding('C9', 'Q1')]], 'unknown code'],
    'coding with unknown quotation' => [fn () => [[doc()], [new ParsedCode('C1', 'A')], [], [new ParsedCoding('C1', 'Q9')]], 'unknown quotation'],
    'duplicate coding' => [fn () => [[doc()], [new ParsedCode('C1', 'A')], [quot()], [new ParsedCoding('C1', 'Q1'), new ParsedCoding('C1', 'Q1')]], 'Duplicate coding'],
    'uncoded quotation returned' => [fn () => [[doc()], [new ParsedCode('C1', 'A')], [quot()], []], 'has no coding'],
]);

it('rejects invalid quotation positions', function (array $args) {
    expect(fn () => quot(...$args))->toThrow(InvalidArgumentException::class);
})->with([
    'page zero' => [['sp' => 0, 'ep' => 1]],
    'end before start page' => [['sp' => 3, 'ep' => 2]],
    'only one index' => [['si' => 1, 'ei' => null]],
    'index zero' => [['si' => 0, 'ei' => 4]],
    'end before start on one page' => [['si' => 9, 'ei' => 4]],
]);

it('allows a cross-page quotation whose end index is smaller, and quotations with no indexes', function () {
    expect(quot(sp: 6, ep: 7, si: 16, ei: 5)->spansPages())->toBeTrue();
    expect(quot(si: null, ei: null)->startIndex)->toBeNull();
});

it('rejects documents without references or with a negative page count', function () {
    expect(fn () => new ParsedDocument('', 'g', 'n', [], 0, 'h'))->toThrow(InvalidArgumentException::class);
    expect(fn () => new ParsedDocument('d', 'g', 'n', [], -1, 'h'))->toThrow(InvalidArgumentException::class);
});
