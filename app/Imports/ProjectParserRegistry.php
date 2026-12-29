<?php

namespace App\Imports;

use App\Imports\Contracts\ProjectParser;
use App\Imports\Exceptions\UnsupportedSourceException;
use LogicException;

/** The adapters the platform knows, by format key. One interface, one registry: not a plug-in system (spec 4.1). */
class ProjectParserRegistry
{
    /** @var array<string, ProjectParser> */
    private array $parsers = [];

    public function register(ProjectParser $parser): static
    {
        $format = $parser->format();
        if ($format === '' || isset($this->parsers[$format])) {
            throw new LogicException("Import format \"{$format}\" is empty or already registered.");
        }
        $this->parsers[$format] = $parser;

        return $this;
    }

    public function get(string $format): ProjectParser
    {
        return $this->parsers[$format] ?? throw UnsupportedSourceException::unknownFormat($format, $this->formats());
    }

    /** @return array<int, string> */
    public function formats(): array
    {
        return array_keys($this->parsers);
    }
}
