<?php

namespace App\Enums;

use App\Models\Score;
use App\Support\Dashboard\ScoreProfile;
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
    case Commitment = 'commitment';
    case PerverseIncentive = 'perverse_incentive';
    case Constraint = 'constraint';
    case Gap = 'gap';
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

    /**
     * The kinds whose evidence can be listed as quotations, in the order of the evidence tabs. A gap is an absence
     * of quotations and a renewal window is a property of a document, so neither has quotations to list.
     *
     * @return list<self>
     */
    public static function withQuotations(): array
    {
        return [self::PerverseIncentive, self::Commitment, self::Constraint, self::Exemplary];
    }

    /** Whether a quotation that carries the score is evidence for an opening of this kind. */
    public function isEvidencedBy(Score $score): bool
    {
        return match ($this) {
            self::PerverseIncentive => $score->group === ScoreGroup::PerverseIncentive,
            self::Constraint => $score->isConstraint(),
            self::Commitment => in_array($score->scalePlace(), [1, 2], true),
            self::Exemplary => in_array($score->scalePlace(), [3, 4, ScoreProfile::EXEMPLARY], true),
            self::Gap, self::Window => false,
        };
    }

    /** How many quotations of a score profile are evidence for an opening of this kind. */
    public function evidenceCountIn(ScoreProfile $profile): int
    {
        return match ($this) {
            self::PerverseIncentive => $profile->regressive(),
            self::Constraint => $profile->constraints,
            self::Commitment => $profile->commitments(),
            self::Exemplary => $profile->delivery(),
            self::Gap, self::Window => 0,
        };
    }

    /** Heading of the list of quotations that are evidence for this kind. */
    public function getEvidenceLabel(): string
    {
        return match ($this) {
            self::Commitment => 'Commitments',
            self::Exemplary => 'Exemplary and operationalized',
            default => $this->getLabel(),
        };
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
