<?php

use App\Imports\Contracts\ProjectParser;
use App\Imports\Data\ParsedDocument;
use App\Imports\Data\ParsedProject;
use App\Imports\Exceptions\UnsupportedSourceException;
use App\Imports\ProjectParserRegistry;

function fakeParser(string $format): ProjectParser
{
    return new class($format) implements ProjectParser
    {
        public function __construct(private string $f) {}

        public function format(): string
        {
            return $this->f;
        }

        public function supports(string $path): bool
        {
            return true;
        }

        public function parse(string $path): ParsedProject
        {
            return new ParsedProject($this->f, 'id', '1', 'n', [], [], [], []);
        }

        public function openDocument(string $path, ParsedDocument $document)
        {
            return fopen('php://memory', 'r');
        }
    };
}

it('returns a registered parser by format', function () {
    $r = (new ProjectParserRegistry)->register($p = fakeParser('one'));

    expect($r->get('one'))->toBe($p)->and($r->formats())->toBe(['one']);
});

it('gives a readable error for an unknown format', function () {
    $r = (new ProjectParserRegistry)->register(fakeParser('one'));

    expect(fn () => $r->get('two'))->toThrow(UnsupportedSourceException::class, 'Unknown import format "two". Available formats: one.');
    expect(fn () => (new ProjectParserRegistry)->get('x'))->toThrow(UnsupportedSourceException::class, 'none');
});

it('refuses a duplicate or empty format key', function () {
    $r = (new ProjectParserRegistry)->register(fakeParser('one'));

    expect(fn () => $r->register(fakeParser('one')))->toThrow(LogicException::class);
    expect(fn () => $r->register(fakeParser('')))->toThrow(LogicException::class);
});

it('has the registry available from the container as a singleton', function () {
    expect(app(ProjectParserRegistry::class))->toBe(app(ProjectParserRegistry::class));
});

it('writes human readable messages', function () {
    expect(UnsupportedSourceException::unsupportedVersion('atlasti', '99.1', ['26.0.102'])->getMessage())
        ->toContain('"99.1"')->toContain('26.0.102');
});
