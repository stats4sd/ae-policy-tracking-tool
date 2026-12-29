<?php

namespace App\Support\Dashboard;

use App\Enums\OpeningType;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Score;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Finds openings for moving national policy in the scored evidence of an assessment: exemplary provisions, perverse
 * incentives, gaps, constraints, commitments that are not yet delivered, and policies that are due for renewal.
 *
 * These are prompts for the assessment team, not conclusions. The thresholds are first proposals.
 */
class EntryPointFinder
{
    /** A priority action needs this many supportive quotations before its commitments are compared with delivery. */
    public const COMMITMENT_MIN_SUPPORTIVE = 5;

    /** Share of supportive quotations that stop at recognition or a plan, from which a priority action is listed. */
    public const COMMITMENT_MIN_SHARE = 60;

    /** A priority action with fewer quotations than this is thinly covered. */
    public const THIN_BELOW_QUOTATIONS = 5;

    /** A policy is due for renewal when it ends from this many years before the assessment year... */
    public const WINDOW_YEARS_BEFORE = 1;

    /** ...to this many years after it. */
    public const WINDOW_YEARS_AFTER = 2;

    public function __construct(private readonly AssessmentSummary $summary) {}

    /**
     * Entry points by kind of opening, strongest first.
     *
     * @return array<string, Collection<int, EntryPoint>> by the value of the OpeningType
     */
    public function all(): array
    {
        $found = collect([
            ...$this->perverseIncentives(),
            ...$this->commitments(),
            ...$this->constraints(),
            ...$this->exemplary(),
            ...$this->gaps(),
            ...$this->windows(),
        ])->groupBy(fn (EntryPoint $entryPoint) => $entryPoint->type->value);

        return collect(OpeningType::cases())
            ->mapWithKeys(fn (OpeningType $type) => [
                $type->value => $found->get($type->value, collect())->sortByDesc('weight')->values(),
            ])
            ->all();
    }

    /** @return Collection<int, EntryPoint> */
    private function perverseIncentives(): Collection
    {
        return $this->priorityActionsWhere(fn (ScoreProfile $profile) => $profile->regressive() > 0)
            ->map(function (PriorityAction $priorityAction) {
                $profile = $this->summary->profileOf($priorityAction);
                $documents = $this->summary->documentCountOf($priorityAction, OpeningType::PerverseIncentive->isEvidencedBy(...));
                $entrenched = $profile->entrenchedRegressive();

                return new EntryPoint(
                    type: OpeningType::PerverseIncentive,
                    headline: $this->count($profile->regressive(), 'regressive quotation').' in '.$this->count($documents, 'document')
                        .($entrenched > 0 ? ", {$entrenched} in law or in operation" : '')
                        .". Scores {$this->signed($profile->score())} now, {$this->signed($profile->scoreWithoutRegressive())} without them.",
                    suggestion: "Review the provisions that work against: {$priorityAction->display_name}",
                    weight: abs($profile->mostSevereRegressive()) * 10000 + $entrenched * 100 + $profile->regressive(),
                    priorityAction: $priorityAction,
                );
            });
    }

    /** @return Collection<int, EntryPoint> */
    private function commitments(): Collection
    {
        return $this->priorityActionsWhere(fn (ScoreProfile $profile) => $profile->supportive() >= self::COMMITMENT_MIN_SUPPORTIVE
            && $profile->commitmentShare() >= self::COMMITMENT_MIN_SHARE)
            ->map(function (PriorityAction $priorityAction) {
                $profile = $this->summary->profileOf($priorityAction);
                $documents = $this->summary->documentCountOf($priorityAction, OpeningType::Commitment->isEvidencedBy(...));

                return new EntryPoint(
                    type: OpeningType::Commitment,
                    headline: "{$profile->commitments()} of {$profile->supportive()} supportive quotations ({$profile->commitmentShare()}%) stop at recognition or a plan, in "
                        .$this->count($documents, 'document').'.',
                    suggestion: "Back the commitments with a mandate, budget and monitoring: {$priorityAction->display_name}",
                    weight: $profile->commitmentShare() * 1000 + $profile->commitments(),
                    priorityAction: $priorityAction,
                );
            });
    }

    /** @return Collection<int, EntryPoint> */
    private function constraints(): Collection
    {
        return $this->priorityActionsWhere(fn (ScoreProfile $profile) => $profile->constraints > 0)
            ->map(function (PriorityAction $priorityAction) {
                $constraints = $this->summary->profileOf($priorityAction)->constraints;
                $documents = $this->summary->documentCountOf($priorityAction, OpeningType::Constraint->isEvidencedBy(...));

                return new EntryPoint(
                    type: OpeningType::Constraint,
                    headline: $this->count($constraints, 'constraint').' named in '.$this->count($documents, 'document').'.',
                    suggestion: "Address the constraints the policies name: {$priorityAction->display_name}",
                    weight: $constraints,
                    priorityAction: $priorityAction,
                );
            });
    }

    /** @return Collection<int, EntryPoint> */
    private function exemplary(): Collection
    {
        return $this->priorityActionsWhere(fn (ScoreProfile $profile) => $profile->counts[4] + $profile->counts[ScoreProfile::EXEMPLARY] > 0)
            ->map(function (PriorityAction $priorityAction) {
                $profile = $this->summary->profileOf($priorityAction);
                $exemplary = $profile->counts[ScoreProfile::EXEMPLARY];
                $operationalized = $profile->counts[4];
                $documents = $this->summary->documentCountOf(
                    $priorityAction,
                    fn (Score $score) => in_array($score->scalePlace(), [4, ScoreProfile::EXEMPLARY], true),
                );

                return new EntryPoint(
                    type: OpeningType::Exemplary,
                    headline: collect([
                        $exemplary > 0 ? "{$exemplary} exemplary" : null,
                        $operationalized > 0 ? "{$operationalized} operationalized" : null,
                    ])->filter()->implode(' and ').' '.Str::plural('quotation', $exemplary + $operationalized).' in '
                        .$this->count($documents, 'document').'.',
                    suggestion: "Protect and extend what already works: {$priorityAction->display_name}",
                    weight: $exemplary * 10000 + $operationalized,
                    priorityAction: $priorityAction,
                );
            });
    }

    /** @return Collection<int, EntryPoint> */
    private function gaps(): Collection
    {
        return $this->priorityActionsWhere(fn (ScoreProfile $profile) => $profile->total() < self::THIN_BELOW_QUOTATIONS)
            ->map(function (PriorityAction $priorityAction) {
                $profile = $this->summary->profileOf($priorityAction);

                return new EntryPoint(
                    type: OpeningType::Gap,
                    headline: $profile->hasEvidence()
                        ? 'Only '.$this->count($profile->total(), 'quotation').' in '.$this->count($this->summary->documentCountOf($priorityAction), 'document').'.'
                        : 'No evidence in the documents reviewed.',
                    suggestion: "Bring into policy: {$priorityAction->display_name}",
                    weight: self::THIN_BELOW_QUOTATIONS - $profile->total(),
                    priorityAction: $priorityAction,
                );
            });
    }

    /** @return Collection<int, EntryPoint> */
    private function windows(): Collection
    {
        $year = (int) ($this->summary->assessment->year ?: now()->year);

        return $this->summary->documents()
            ->filter(fn (PolicyDocument $document) => $document->end_year !== null
                && $document->end_year >= $year - self::WINDOW_YEARS_BEFORE
                && $document->end_year <= $year + self::WINDOW_YEARS_AFTER)
            ->toBase()
            ->map(function (PolicyDocument $document) use ($year) {
                $profile = $this->summary->profileOf($document);

                return new EntryPoint(
                    type: OpeningType::Window,
                    headline: ($document->end_year < $year ? 'Ended in' : 'Runs to')." {$document->end_year}. Holds "
                        .$this->count($profile->commitments(), 'commitment').', '
                        .$this->count($profile->regressive(), 'regressive quotation').' and '
                        .$this->count($profile->constraints, 'constraint').' across '
                        .$this->count($this->summary->priorityActionCountOf($document), 'priority action').'.',
                    suggestion: "Use the renewal of {$document->display_title}",
                    weight: $profile->total() - abs($document->end_year - $year),
                    policyDocument: $document,
                );
            });
    }

    /**
     * The priority actions whose scores pass the test.
     *
     * @param  Closure(ScoreProfile): bool  $test
     * @return Collection<int, PriorityAction>
     */
    private function priorityActionsWhere(Closure $test): Collection
    {
        return $this->summary->priorityActions()
            ->toBase()
            ->filter(fn (PriorityAction $priorityAction) => $test($this->summary->profileOf($priorityAction)));
    }

    private function count(int $number, string $noun): string
    {
        return $number.' '.Str::plural($noun, $number);
    }

    private function signed(int $score): string
    {
        return $score > 0 ? "+{$score}" : (string) $score;
    }
}
