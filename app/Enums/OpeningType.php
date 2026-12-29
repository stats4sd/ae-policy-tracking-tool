<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * The kind of opening a recommended action uses to move national policy towards agroecology. The summary finds
 * entry points of each kind in the scored quotations, and the team writes its recommended actions against them.
 *
 * The first four use the headings of the country policy reports. The last two are suggested by the tool and have
 * no heading in the reports.
 */
enum OpeningType: string implements HasColor, HasIcon, HasLabel
{
    case Exemplary = 'exemplary';
    case PerverseIncentive = 'perverse_incentive';
    case Gap = 'gap';
    case Constraint = 'constraint';
    case Commitment = 'commitment';
    case Window = 'window';

    public function getLabel(): string
    {
        return match ($this) {
            self::Exemplary => 'Exemplary provisions',
            self::PerverseIncentive => 'Perverse incentives',
            self::Gap => 'Gaps',
            self::Constraint => 'Constraints',
            self::Commitment => 'Commitments to deliver on',
            self::Window => 'Policies due for renewal',
        };
    }

    /** What an opening of this kind is, in one line. */
    public function getDescription(): string
    {
        return match ($this) {
            self::Exemplary => 'Transformative and exemplary provisions to protect and replicate',
            self::PerverseIncentive => 'Provisions and contradictions that work against agroecology',
            self::Gap => 'Priority actions the policies hardly cover',
            self::Constraint => 'Constraints the policies themselves name',
            self::Commitment => 'Commitments not yet backed by law, budget or monitoring',
            self::Window => 'Policies whose period ends around the assessment year',
        };
    }

    /** Whether the kind is a heading of the country policy reports. The others are suggested by the tool. */
    public function isReportHeading(): bool
    {
        return ! in_array($this, [self::Commitment, self::Window], true);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Exemplary => 'success',
            self::PerverseIncentive => 'danger',
            self::Constraint => 'warning',
            self::Commitment => 'info',
            self::Gap, self::Window => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Exemplary => Heroicon::OutlinedTrophy,
            self::PerverseIncentive => Heroicon::OutlinedWrenchScrewdriver,
            self::Gap => Heroicon::OutlinedPuzzlePiece,
            self::Constraint => Heroicon::OutlinedLockOpen,
            self::Commitment => Heroicon::OutlinedRocketLaunch,
            self::Window => Heroicon::OutlinedCalendarDays,
        };
    }
}
