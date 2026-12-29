<?php

namespace App\Enums;

/** How sure auto-mapping was about a code (spec 6.3). */
enum ImportMatchStatus: string
{
    case Matched = 'matched';
    case Suggested = 'suggested';
    case New = 'new';
    case Unmapped = 'unmapped';
}
