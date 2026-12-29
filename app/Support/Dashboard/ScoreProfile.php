<?php

namespace App\Support\Dashboard;

use App\Enums\ScoreGroup;

/**
 * The scores of a set of quotations: how many carry each score, how many are constraints and how many have no score
 * yet. It gives the aggregate score of the set by the rule in docs/CFS Policy Tracking Scoring System.md:
 * highest alignment score, plus 1 if any quotation is exemplary, minus the size of the most severe regressive score.
 */
final readonly class ScoreProfile
{
    /** Every score a quotation can carry, most regressive first. Exemplary is 5. */
    public const SCALE = [-4, -3, -2, -1, 1, 2, 3, 4, 5];

    public const EXEMPLARY = 5;

    /** @var array<int, int> */
    public array $counts;

    /**
     * @param  array<int, int>  $counts  number of quotations by score value
     */
    public function __construct(array $counts = [], public int $constraints = 0, public int $unscored = 0)
    {
        $this->counts = array_replace(array_fill_keys(self::SCALE, 0), array_intersect_key($counts, array_flip(self::SCALE)));
    }

    /**
     * Where a score is counted: its place on the scale, 'constraint', or 'unscored' when there is no score.
     * Reads the group of the score, not the sign of its value.
     */
    public static function bucket(?ScoreGroup $group, ?int $value): int|string
    {
        return match ($group) {
            ScoreGroup::GoingBeyond => self::EXEMPLARY,
            ScoreGroup::Alignment => max(1, min(4, (int) $value)),
            ScoreGroup::PerverseIncentive => -max(1, min(4, abs((int) $value))),
            ScoreGroup::Constraint => 'constraint',
            null => 'unscored',
        };
    }

    /**
     * @param  iterable<array{0: int|string, 1: int}>  $pairs  [bucket, number of quotations]
     */
    public static function fromBuckets(iterable $pairs): self
    {
        $counts = [];
        $constraints = 0;
        $unscored = 0;

        foreach ($pairs as [$bucket, $count]) {
            if ($bucket === 'constraint') {
                $constraints += $count;
            } elseif ($bucket === 'unscored') {
                $unscored += $count;
            } else {
                $counts[$bucket] = ($counts[$bucket] ?? 0) + $count;
            }
        }

        return new self($counts, $constraints, $unscored);
    }

    public static function merge(self ...$profiles): self
    {
        $counts = [];

        foreach ($profiles as $profile) {
            foreach ($profile->counts as $score => $count) {
                $counts[$score] = ($counts[$score] ?? 0) + $count;
            }
        }

        return new self(
            $counts,
            array_sum(array_map(fn (self $profile) => $profile->constraints, $profiles)),
            array_sum(array_map(fn (self $profile) => $profile->unscored, $profiles)),
        );
    }

    /** Quotations with a score on the scale. Constraints and unscored quotations are not among them. */
    public function scored(): int
    {
        return array_sum($this->counts);
    }

    public function total(): int
    {
        return $this->scored() + $this->constraints + $this->unscored;
    }

    public function hasEvidence(): bool
    {
        return $this->total() > 0;
    }

    /** Highest alignment score, 1 to 4. 0 when there is none. */
    public function highestAlignment(): int
    {
        foreach ([4, 3, 2, 1] as $score) {
            if ($this->counts[$score] > 0) {
                return $score;
            }
        }

        return 0;
    }

    /** Most severe regressive score, -1 to -4. 0 when there is none. */
    public function mostSevereRegressive(): int
    {
        foreach ([-4, -3, -2, -1] as $score) {
            if ($this->counts[$score] > 0) {
                return $score;
            }
        }

        return 0;
    }

    public function hasExemplary(): bool
    {
        return $this->counts[self::EXEMPLARY] > 0;
    }

    /** The aggregate score, from -4 to 5. 0 when nothing is scored. */
    public function score(): int
    {
        return $this->scoreWithoutRegressive() + $this->mostSevereRegressive();
    }

    /** What the score would be if no quotation were regressive. */
    public function scoreWithoutRegressive(): int
    {
        return $this->highestAlignment() + ($this->hasExemplary() ? 1 : 0);
    }

    /** Quotations that support the recommendation: scores 1 to 5. */
    public function supportive(): int
    {
        return $this->commitments() + $this->delivery();
    }

    /** Quotations that work against it: scores -1 to -4. */
    public function regressive(): int
    {
        return $this->counts[-1] + $this->counts[-2] + $this->counts[-3] + $this->counts[-4];
    }

    /** Regressive quotations that are in law or in operation: scores -3 and -4. */
    public function entrenchedRegressive(): int
    {
        return $this->counts[-3] + $this->counts[-4];
    }

    /** Supportive quotations that stop at recognition or a plan: Nominal and Programmatic. */
    public function commitments(): int
    {
        return $this->counts[1] + $this->counts[2];
    }

    /** Supportive quotations that are in law, resourced or exemplary: scores 3 to 5. */
    public function delivery(): int
    {
        return $this->counts[3] + $this->counts[4] + $this->counts[self::EXEMPLARY];
    }

    /** Share of the supportive quotations that stop at recognition or a plan, 0 to 100. Null without any. */
    public function commitmentShare(): ?int
    {
        return $this->supportive() > 0 ? (int) round($this->commitments() / $this->supportive() * 100) : null;
    }
}
