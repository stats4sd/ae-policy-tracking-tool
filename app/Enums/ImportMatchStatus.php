<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** How sure auto-mapping was about a code (spec 6.3). */
enum ImportMatchStatus: string implements HasColor, HasLabel
{
    case Matched = 'matched';
    case Suggested = 'suggested';
    case New = 'new';
    case Unmapped = 'unmapped';

    public function getLabel(): string
    {
        return match ($this) {
            self::Matched => 'Matched',
            self::Suggested => 'Check',
            self::New => 'New action',
            self::Unmapped => 'Not decided',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Matched => 'success',
            self::Suggested, self::New => 'warning',
            self::Unmapped => 'danger',
        };
    }
}
