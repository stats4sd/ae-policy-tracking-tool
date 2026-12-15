<?php

namespace App\Imports\Atlasti;

final readonly class PlutPages
{
    /**
     * @param  array<int, string>  $pages  page number => text (UTF-8, as stored: lines end with CRLF)
     * @param  array<int, string>  $warnings
     */
    public function __construct(public array $pages, public array $warnings = []) {}
}
