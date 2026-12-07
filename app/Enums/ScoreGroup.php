<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The family a score belongs to. Aggregation reads the group, not the sign or size of the value.
 */
enum ScoreGroup: string implements HasColor, HasLabel
{
    case Alignment = 'alignment';
    case GoingBeyond = 'going_beyond';
    case PerverseIncentive = 'perverse_incentive';
    case Constraint = 'constraint';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Alignment => 'Alignment',
            self::GoingBeyond => 'Going beyond',
            self::PerverseIncentive => 'Perverse incentive',
            self::Constraint => 'Constraint',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Alignment => 'info',
            self::GoingBeyond => 'success',
            self::PerverseIncentive => 'danger',
            self::Constraint => 'warning',
        };
    }
}
