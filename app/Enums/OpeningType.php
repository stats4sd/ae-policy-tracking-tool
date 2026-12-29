<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * The kind of opening a recommended action uses to move national policy towards agroecology. The summary finds
 * entry points of each kind in the scored quotations, and the team writes its recommended actions against them.
 */
enum OpeningType: string implements HasColor, HasIcon, HasLabel
{
    case Reform = 'reform';
    case Deliver = 'deliver';
    case Unblock = 'unblock';
    case BuildOn = 'build_on';
    case FillGap = 'fill_gap';
    case Window = 'window';

    public function getLabel(): string
    {
        return match ($this) {
            self::Reform => 'Reform',
            self::Deliver => 'Deliver',
            self::Unblock => 'Unblock',
            self::BuildOn => 'Build on',
            self::FillGap => 'Fill the gap',
            self::Window => 'Use the window',
        };
    }

    /** What an opening of this kind is, in one line. */
    public function getDescription(): string
    {
        return match ($this) {
            self::Reform => 'Provisions that work against agroecology',
            self::Deliver => 'Commitments not yet backed by law, budget or monitoring',
            self::Unblock => 'Constraints the policies themselves name',
            self::BuildOn => 'Strong provisions to protect and replicate',
            self::FillGap => 'Priority actions the policies hardly cover',
            self::Window => 'Policies that are due for renewal',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Reform => 'danger',
            self::Deliver => 'info',
            self::Unblock => 'warning',
            self::BuildOn => 'success',
            self::FillGap, self::Window => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Reform => Heroicon::OutlinedWrenchScrewdriver,
            self::Deliver => Heroicon::OutlinedRocketLaunch,
            self::Unblock => Heroicon::OutlinedLockOpen,
            self::BuildOn => Heroicon::OutlinedTrophy,
            self::FillGap => Heroicon::OutlinedPuzzlePiece,
            self::Window => Heroicon::OutlinedCalendarDays,
        };
    }
}
