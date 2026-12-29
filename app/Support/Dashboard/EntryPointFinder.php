<?php

namespace App\Support\Dashboard;

use App\Enums\OpeningType;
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
     * @return array<string, Collection<int, array{type: OpeningType, priority_action_id: int|null, policy_document_id: int|null, code: string|null, title: string, headline: string, suggestion: string, weight: int|float}>>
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
        ])->groupBy(fn (array $entry) => $entry['type']->value);

        return collect(OpeningType::cases())
            ->mapWithKeys(fn (OpeningType $type) => [
                $type->value => $found->get($type->value, collect())->sortByDesc('weight')->values(),
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function perverseIncentives(): array
    {
        return $this->summary->priorityActions()
            ->filter(fn (array $action) => $action['profile']->regressive() > 0)
            ->map(function (array $action) {
                $profile = $action['profile'];
                $documents = $this->documentCount($action, OpeningType::PerverseIncentive->isEvidencedBy(...));
                $entrenched = $profile->entrenchedRegressive();

                return $this->entry(
                    OpeningType::PerverseIncentive,
                    $action,
                    $this->count($profile->regressive(), 'regressive quotation').' in '.$this->count($documents, 'document')
                        .($entrenched > 0 ? ", {$entrenched} in law or in operation" : '')
                        .". Scores {$this->signed($profile->score())} now, {$this->signed($profile->scoreWithoutRegressive())} without them.",
                    "Review the provisions that work against: {$action['short_name']}",
                    abs($profile->mostSevereRegressive()) * 10000 + $entrenched * 100 + $profile->regressive(),
                );
            })
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function commitments(): array
    {
        return $this->summary->priorityActions()
            ->filter(fn (array $action) => $action['profile']->supportive() >= self::COMMITMENT_MIN_SUPPORTIVE
                && $action['profile']->commitmentShare() >= self::COMMITMENT_MIN_SHARE)
            ->map(function (array $action) {
                $profile = $action['profile'];

                return $this->entry(
                    OpeningType::Commitment,
                    $action,
                    "{$profile->commitments()} of {$profile->supportive()} supportive quotations ({$profile->commitmentShare()}%) stop at recognition or a plan, in "
                        .$this->count($this->documentCount($action, OpeningType::Commitment->isEvidencedBy(...)), 'document').'.',
                    "Back the commitments with a mandate, budget and monitoring: {$action['short_name']}",
                    $profile->commitmentShare() * 1000 + $profile->commitments(),
                );
            })
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function constraints(): array
    {
        return $this->summary->priorityActions()
            ->filter(fn (array $action) => $action['profile']->constraints > 0)
            ->map(fn (array $action) => $this->entry(
                OpeningType::Constraint,
                $action,
                $this->count($action['profile']->constraints, 'constraint').' named in '.$this->count($this->documentCount($action, OpeningType::Constraint->isEvidencedBy(...)), 'document').'.',
                "Address the constraints the policies name: {$action['short_name']}",
                $action['profile']->constraints,
            ))
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function exemplary(): array
    {
        return $this->summary->priorityActions()
            ->filter(fn (array $action) => $action['profile']->counts[4] + $action['profile']->counts[ScoreProfile::EXEMPLARY] > 0)
            ->map(function (array $action) {
                $exemplary = $action['profile']->counts[ScoreProfile::EXEMPLARY];
                $operationalized = $action['profile']->counts[4];

                return $this->entry(
                    OpeningType::Exemplary,
                    $action,
                    collect([
                        $exemplary > 0 ? "{$exemplary} exemplary" : null,
                        $operationalized > 0 ? "{$operationalized} operationalized" : null,
                    ])->filter()->implode(' and ').' '.Str::plural('quotation', $exemplary + $operationalized).' in '
                        .$this->count($this->documentCount($action, fn (Score $score) => in_array($score->scalePlace(), [4, ScoreProfile::EXEMPLARY], true)), 'document').'.',
                    "Protect and extend what already works: {$action['short_name']}",
                    $exemplary * 10000 + $operationalized,
                );
            })
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function gaps(): array
    {
        return $this->summary->priorityActions()
            ->filter(fn (array $action) => $action['profile']->total() < self::THIN_BELOW_QUOTATIONS)
            ->map(fn (array $action) => $this->entry(
                OpeningType::Gap,
                $action,
                $action['profile']->hasEvidence()
                    ? 'Only '.$this->count($action['profile']->total(), 'quotation').' in '.$this->count($action['documents'], 'document').'.'
                    : 'No evidence in the documents reviewed.',
                "Bring into policy: {$action['short_name']}",
                self::THIN_BELOW_QUOTATIONS - $action['profile']->total(),
            ))
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function windows(): array
    {
        $year = (int) ($this->summary->assessment->year ?: now()->year);

        return $this->summary->documents()
            ->filter(fn (array $document) => $document['end_year'] !== null
                && $document['end_year'] >= $year - self::WINDOW_YEARS_BEFORE
                && $document['end_year'] <= $year + self::WINDOW_YEARS_AFTER)
            ->map(function (array $document) use ($year) {
                $profile = $document['profile'];

                return [
                    'type' => OpeningType::Window,
                    'priority_action_id' => null,
                    'policy_document_id' => $document['id'],
                    'code' => null,
                    'title' => $document['title'],
                    'headline' => ($document['end_year'] < $year ? 'Ended in' : 'Runs to')." {$document['end_year']}. Holds "
                        .$this->count($profile->commitments(), 'commitment').', '
                        .$this->count($profile->regressive(), 'regressive quotation').' and '
                        .$this->count($profile->constraints, 'constraint').' across '
                        .$this->count(count($document['by_priority_action']), 'priority action').'.',
                    'suggestion' => "Use the renewal of {$document['title']}",
                    'weight' => $profile->total() - abs($document['end_year'] - $year),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>
     */
    private function entry(OpeningType $type, array $action, string $headline, string $suggestion, int|float $weight): array
    {
        return [
            'type' => $type,
            'priority_action_id' => $action['id'],
            'policy_document_id' => null,
            'code' => $action['code'],
            'title' => $action['short_name'],
            'headline' => $headline,
            'suggestion' => $suggestion,
            'weight' => $weight,
        ];
    }

    /**
     * Number of documents in which a priority action has a quotation with a score that passes the test.
     *
     * @param  array<string, mixed>  $action
     * @param  Closure(Score): bool  $isEvidence
     */
    private function documentCount(array $action, Closure $isEvidence): int
    {
        return $action['links']
            ->filter(fn (object $link) => $link->score !== null && $isEvidence($link->score))
            ->unique('policy_document_id')
            ->count();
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
