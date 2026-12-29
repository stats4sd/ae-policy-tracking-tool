<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a source code becomes on the platform (spec 6.3). */
enum ImportCodeTarget: string implements HasLabel
{
    case PriorityAction = 'priority_action';
    case Score = 'score';
    case Constraint = 'constraint';
    case Ignore = 'ignore';
    case Unmapped = 'unmapped';

    public function getLabel(): string
    {
        return match ($this) {
            self::PriorityAction => 'Priority action',
            self::Score => 'Score',
            self::Constraint => 'Constraint',
            self::Ignore => 'Ignore',
            self::Unmapped => 'Not decided',
        };
    }
}
