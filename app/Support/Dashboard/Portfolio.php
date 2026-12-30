<?php

namespace App\Support\Dashboard;

use App\Enums\AssessmentStatus;
use App\Models\Assessment;
use App\Models\Recommendation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every assessment of the installation side by side, for the admin landing page. Soft-deleted assessments are left out.
 *
 * Each assessment has its own list of priority actions, so nothing here compares or adds up priority actions across
 * assessments. Assessments are compared by the five CFS recommendations, which are the same for all of them.
 *
 * @phpstan-type RecommendationCell array{id: int, label: string, short_title: string, score: int|null, profile: ScoreProfile}
 * @phpstan-type Row array{
 *     id: int,
 *     title: string,
 *     jurisdiction_id: int|null,
 *     jurisdiction: string|null,
 *     country_id: string|null,
 *     country: string|null,
 *     status: AssessmentStatus,
 *     documents: int,
 *     quotations: int,
 *     priority_actions: int,
 *     priority_actions_with_evidence: int,
 *     recommendations: array<int, RecommendationCell>,
 *     index: float|null,
 *     overall: ScoreProfile,
 *     recommended_actions: int,
 *     last_activity: CarbonInterface,
 *     days_idle: int,
 * }
 */
class Portfolio
{
    /** An In Progress assessment is stalled when it has had no activity for this many days. */
    public const STALLED_AFTER_DAYS = 60;

    /** Statuses in which an assessment is expected to have recommended actions written. */
    public const RECOMMENDED_ACTIONS_EXPECTED_IN = [AssessmentStatus::Review, AssessmentStatus::Finalised];

    /** @var Collection<int, Row>|null */
    private ?Collection $rows = null;

    public static function make(): self
    {
        return new self;
    }

    /**
     * One row per assessment, by title. All statuses, or only the given one.
     *
     * - quotations: verified quotations (verified, or added by a person), not deleted, linked to a priority action or not.
     * - recommendations: the five CFS recommendations by id. The score is null when the assessment has no scored
     *   quotation under the recommendation (none at all, or only constraints and quotations without a score).
     * - last_activity: the latest `updated_at` among the assessment itself, its policy documents and its quotations
     *   (deleted quotations too: deleting one is activity). Changes to statements, priority actions or team
     *   members do not count.
     * - days_idle: whole days from last_activity to now.
     *
     * @return Collection<int, Row>
     */
    public function rows(?AssessmentStatus $status = null): Collection
    {
        $this->rows ??= $this->buildRows();

        return $status === null
            ? $this->rows
            : $this->rows->filter(fn (array $row) => $row['status'] === $status)->values();
    }

    /**
     * Totals over every assessment, whatever its status.
     *
     * @return array{assessments: int, jurisdictions: int, countries: int, by_status: array<string, int>, documents: int, quotations: int}
     */
    public function stats(): array
    {
        $rows = $this->rows();

        return [
            'assessments' => $rows->count(),
            'jurisdictions' => $rows->pluck('jurisdiction_id')->filter()->unique()->count(),
            'countries' => $rows->pluck('country_id')->filter()->unique()->count(),
            'by_status' => collect(AssessmentStatus::cases())
                ->mapWithKeys(fn (AssessmentStatus $status) => [
                    $status->value => $rows->filter(fn (array $row) => $row['status'] === $status)->count(),
                ])
                ->all(),
            'documents' => $rows->sum('documents'),
            'quotations' => $rows->sum('quotations'),
        ];
    }

    /**
     * Assessments an administrator should look at. An assessment can appear under several rules.
     *
     * - stalled: In Progress, and no activity (see rows()) for STALLED_AFTER_DAYS days or more.
     * - review: the status is Review, so it is waiting for someone to review it.
     * - no_recommended_actions: Review or Finalised, and the team has written no recommended action.
     *
     * @return Collection<int, array{rule: string, label: string, color: string, assessment_id: int, title: string, detail: string}>
     */
    public function signals(): Collection
    {
        return $this->rows()->flatMap(function (array $row) {
            $signals = [];

            if ($this->isStalled($row)) {
                $signals[] = $this->signal($row, 'stalled', 'Stalled', 'danger', "no activity for {$row['days_idle']} days");
            }

            if ($row['status'] === AssessmentStatus::Review) {
                $signals[] = $this->signal($row, 'review', 'Awaiting review', 'warning', 'in Review, last activity '.$row['last_activity']->format('j M Y'));
            }

            if (in_array($row['status'], self::RECOMMENDED_ACTIONS_EXPECTED_IN, true) && $row['recommended_actions'] === 0) {
                $signals[] = $this->signal($row, 'no_recommended_actions', 'No recommended actions', 'gray', "{$row['status']->getLabel()}, but no recommended actions written yet");
            }

            return $signals;
        })->values();
    }

    /** @param Row $row */
    public function isStalled(array $row): bool
    {
        return $row['status'] === AssessmentStatus::InProgress && $row['days_idle'] >= self::STALLED_AFTER_DAYS;
    }

    /**
     * The five CFS recommendations compared across assessments. Dropped assessments are left out.
     *
     * - assessments: how many assessments are compared (the same for every recommendation).
     * - with_evidence: assessments with at least one verified quotation under the recommendation.
     * - lowest, median, highest: of the recommendation score, among the assessments with a scored quotation under
     *   it. Null when there are none.
     * - with_regressive: assessments with at least one regressive quotation (-1 to -4) under it.
     * - profile: the quotations of all those assessments together.
     *
     * @return Collection<int, array{id: int, label: string, short_title: string, assessments: int, with_evidence: int, lowest: int|null, median: float|null, highest: int|null, with_regressive: int, profile: ScoreProfile}>
     */
    public function byRecommendation(): Collection
    {
        $rows = $this->rows()->filter(fn (array $row) => $row['status'] !== AssessmentStatus::Dropped);

        return Recommendation::query()->orderBy('id')->get()
            ->mapWithKeys(function (Recommendation $recommendation) use ($rows) {
                $profiles = $rows
                    ->map(fn (array $row) => $row['recommendations'][$recommendation->id]['profile'] ?? null)
                    ->filter(fn (?ScoreProfile $profile) => $profile?->hasEvidence());

                $scores = $profiles
                    ->filter(fn (ScoreProfile $profile) => $profile->scored() > 0)
                    ->map(fn (ScoreProfile $profile) => $profile->score());

                return [$recommendation->id => [
                    'id' => $recommendation->id,
                    'label' => self::recommendationLabel($recommendation->id),
                    'short_title' => $recommendation->display_title,
                    'assessments' => $rows->count(),
                    'with_evidence' => $profiles->count(),
                    'lowest' => $scores->min(),
                    'median' => $scores->isEmpty() ? null : (float) $scores->median(),
                    'highest' => $scores->max(),
                    'with_regressive' => $profiles->filter(fn (ScoreProfile $profile) => $profile->regressive() > 0)->count(),
                    'profile' => ScoreProfile::merge(...$profiles->values()->all()),
                ]];
            });
    }

    /**
     * The recommendation headings of the table, by recommendation id.
     *
     * @return array<int, array{label: string, short_title: string}>
     */
    public function recommendationHeadings(): array
    {
        return Recommendation::query()->orderBy('id')->get()
            ->mapWithKeys(fn (Recommendation $recommendation) => [$recommendation->id => [
                'label' => self::recommendationLabel($recommendation->id),
                'short_title' => $recommendation->display_title,
            ]])
            ->all();
    }

    /** "R1" to "R5": the recommendation id is the first number of the code of its priority actions. */
    public static function recommendationLabel(int $recommendationId): string
    {
        return "R{$recommendationId}";
    }

    /** @return Collection<int, Row> */
    private function buildRows(): Collection
    {
        $assessments = Assessment::query()
            ->with('jurisdiction.country')
            ->withCount(['policyDocuments', 'recommendedActions'])
            ->withMax('policyDocuments', 'updated_at')
            ->orderBy('title')
            ->orderBy('id')
            ->get();

        $quotations = $this->quotationTotals();
        $now = CarbonImmutable::now();

        return $assessments->map(function (Assessment $assessment) use ($quotations, $now) {
            $summary = AssessmentSummary::for($assessment);
            $ownQuotations = $quotations->get($assessment->id);

            $lastActivity = collect([
                $assessment->updated_at,
                $assessment->policy_documents_max_updated_at,
                $ownQuotations?->last_updated_at,
            ])->filter()->map(fn (mixed $date) => CarbonImmutable::parse($date))->max() ?? $now;

            return [
                'id' => $assessment->id,
                'title' => $assessment->getFilamentName(),
                'jurisdiction_id' => $assessment->jurisdiction_id,
                'jurisdiction' => $assessment->jurisdiction?->name,
                'country_id' => $assessment->jurisdiction?->country_id,
                'country' => $assessment->jurisdiction?->country?->name,
                'status' => $assessment->status,
                'documents' => (int) $assessment->policy_documents_count,
                'quotations' => (int) ($ownQuotations?->verified ?? 0),
                'priority_actions' => $summary->priorityActions()->count(),
                'priority_actions_with_evidence' => $summary->priorityActionsWithEvidence()->count(),
                'recommendations' => $summary->recommendations()
                    ->toBase()
                    ->map(function (Recommendation $recommendation) use ($summary) {
                        $profile = $summary->profileOf($recommendation);

                        return [
                            'id' => $recommendation->id,
                            'label' => self::recommendationLabel($recommendation->id),
                            'short_title' => $recommendation->display_title,
                            'score' => $profile->scored() > 0 ? $profile->score() : null,
                            'profile' => $profile,
                        ];
                    })
                    ->all(),
                'index' => $summary->index(),
                'overall' => $summary->overall(),
                'recommended_actions' => (int) $assessment->recommended_actions_count,
                'last_activity' => $lastActivity,
                'days_idle' => max(0, (int) floor($lastActivity->diffInDays($now))),
            ];
        });
    }

    /**
     * For every assessment at once: its number of verified quotations and when a quotation last changed.
     *
     * @return Collection<int, object{assessment_id: int, verified: int, last_updated_at: string|null}>
     */
    private function quotationTotals(): Collection
    {
        return DB::table('extracts')
            ->join('policy_documents', 'policy_documents.id', '=', 'extracts.policy_document_id')
            ->groupBy('policy_documents.assessment_id')
            ->get([
                'policy_documents.assessment_id',
                DB::raw('sum(case when extracts.deleted_at is null and (extracts.verified = 1 or extracts.automatic = 0) then 1 else 0 end) as verified'),
                DB::raw('max(extracts.updated_at) as last_updated_at'),
            ])
            ->keyBy('assessment_id');
    }

    /**
     * @param  Row  $row
     * @return array{rule: string, label: string, color: string, assessment_id: int, title: string, detail: string}
     */
    private function signal(array $row, string $rule, string $label, string $color, string $detail): array
    {
        return [
            'rule' => $rule,
            'label' => $label,
            'color' => $color,
            'assessment_id' => $row['id'],
            'title' => $row['title'],
            'detail' => $detail,
        ];
    }
}
