<?php

namespace App\Enums;

/** What a source code becomes on the platform (spec 6.3). */
enum ImportCodeTarget: string
{
    case PriorityAction = 'priority_action';
    case Score = 'score';
    case Constraint = 'constraint';
    case Ignore = 'ignore';
    case Unmapped = 'unmapped';
}
