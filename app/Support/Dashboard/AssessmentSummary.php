<?php

namespace App\Support\Dashboard;

use App\Enums\OpeningType;
use App\Models\Assessment;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Score;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The scored evidence of one assessment, aggregated for the dashboards: by priority action, by CFS recommendation
 * and by policy document. Only verified quotations count (verified, or added by a person).
 *
 * A quotation linked to several priority actions counts once for each of them, and once in a recommendation, a
 * document or the whole assessment for each distinct score it carries there.
 */
class AssessmentSummary
{
    /** @var Collection<int, object{extract_id: int, priority_action_id: int, policy_document_id: int, score: Score|null, place: int|null}>|null */
    private ?Collection $links = null;

    /** @var Collection<int, Score>|null */
    private ?Collection $scores = null;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $priorityActions = null;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $recommendations = null;

    public function __construct(public readonly Assessment $assessment) {}

    public static function for(Assessment $assessment): self
    {
        return new self($assessment);
    }

    /**
     * Every verified quotation and priority action pair of the assessment, with the score of the pair and its place
     * on the scale. Read as plain rows: there can be thousands, and nothing here needs the models.
     */
    private function links(): Collection
    {
        return $this->links ??= $this->assessment->verifiedExtracts()
            ->join('extract_priority_action as link', 'link.extract_id', '=', 'extracts.id')
            ->toBase()
            ->get(['link.extract_id', 'link.priority_action_id', 'extracts.policy_document_id', 'link.score_id'])
            ->map(function (object $row) {
                $score = $this->scores()->get($row->score_id);

                return (object) [
                    'extract_id' => (int) $row->extract_id,
                    'priority_action_id' => (int) $row->priority_action_id,
                    'policy_document_id' => (int) $row->policy_document_id,
                    'score' => $score,
                    'place' => $score?->scalePlace(),
                ];
            });
    }

    /** @return Collection<int, Score> every score, by id */
    private function scores(): Collection
    {
        return $this->scores ??= Score::all()->keyBy('id');
    }

    /**
     * A quotation counts once for each distinct place on the scale it carries among the links, once as a constraint
     * and once as not scored.
     *
     * @param  Collection<int, object>  $links
     */
    private function profile(Collection $links): ScoreProfile
    {
        [$scored, $others] = $links->partition(fn (object $link) => $link->place !== null);
        [$constraints, $unscored] = $others->partition(fn (object $link) => (bool) $link->score?->isConstraint());

        return new ScoreProfile(
            $scored->unique(fn (object $link) => "{$link->extract_id}|{$link->place}")->countBy('place')->all(),
            $constraints->unique('extract_id')->count(),
            $unscored->unique('extract_id')->count(),
        );
    }

    /** The scores of every verified quotation in the assessment. */
    public function overall(): ScoreProfile
    {
        return $this->profile($this->links());
    }

    /** Number of verified quotations linked to a priority action. */
    public function quotationCount(): int
    {
        return $this->links()->unique('extract_id')->count();
    }

    /**
     * The assessment's own priority actions, in order, with their evidence.
     *
     * @return Collection<int, array{id: int, code: string, short_name: string, name: string, recommendation_id: int, profile: ScoreProfile, documents: int, statements: int, links: Collection<int, object>}>
     */
    public function priorityActions(): Collection
    {
        if ($this->priorityActions !== null) {
            return $this->priorityActions;
        }

        $links = $this->links()->groupBy('priority_action_id');

        return $this->priorityActions = $this->assessment->priorityActions()->ordered()->withCount('statements')->get()
            ->mapWithKeys(function (PriorityAction $action) use ($links) {
                $own = $links->get($action->id, collect());

                return [$action->id => [
                    'id' => $action->id,
                    'code' => $action->code,
                    'short_name' => $action->short_name ?: $action->name,
                    'name' => $action->name,
                    'recommendation_id' => $action->recommendation_id,
                    'profile' => $this->profile($own),
                    'documents' => $own->unique('policy_document_id')->count(),
                    'statements' => (int) $action->statements_count,
                    'links' => $own,
                ]];
            });
    }

    /**
     * The five CFS recommendations with the evidence of this assessment's priority actions under each.
     *
     * @return Collection<int, array{id: int, code: string, short_title: string, name: string, profile: ScoreProfile, documents: int, priority_actions: int, evidenced: int}>
     */
    public function recommendations(): Collection
    {
        if ($this->recommendations !== null) {
            return $this->recommendations;
        }

        $actions = $this->priorityActions()->groupBy('recommendation_id');

        return $this->recommendations = Recommendation::query()->orderBy('id')->get()
            ->mapWithKeys(function (Recommendation $recommendation) use ($actions) {
                $own = $actions->get($recommendation->id, collect());
                $links = $own->flatMap(fn (array $action) => $action['links']);

                return [$recommendation->id => [
                    'id' => $recommendation->id,
                    'code' => (string) ($recommendation->code ?: $recommendation->id),
                    'short_title' => $recommendation->short_title ?: $recommendation->name,
                    'name' => $recommendation->name,
                    'profile' => $this->profile($links),
                    'documents' => $links->unique('policy_document_id')->count(),
                    'priority_actions' => $own->count(),
                    'evidenced' => $own->filter(fn (array $action) => $action['profile']->hasEvidence())->count(),
                ]];
            });
    }

    /**
     * The mean of the recommendation scores (the country index in the scoring document), to one decimal.
     * A recommendation without evidence scores 0. Null when nothing in the assessment is scored yet.
     */
    public function index(): ?float
    {
        $recommendations = $this->recommendations();

        if ($recommendations->isEmpty() || $this->overall()->scored() === 0) {
            return null;
        }

        return round($recommendations->avg(fn (array $recommendation) => $recommendation['profile']->score()), 1);
    }

    /**
     * Every policy document of the assessment, most evidence first, with its scores overall and by recommendation.
     *
     * @return Collection<int, array{id: int, title: string, year: int|null, end_year: int|null, type: string|null, profile: ScoreProfile, by_recommendation: array<int, ScoreProfile>, by_priority_action: array<int, ScoreProfile>}>
     */
    public function documents(): Collection
    {
        $links = $this->links()->groupBy('policy_document_id');
        $recommendationOf = $this->priorityActions()->map(fn (array $action) => $action['recommendation_id']);

        return $this->assessment->policyDocuments()->with('documentType')->get()
            ->map(function (PolicyDocument $document) use ($links, $recommendationOf) {
                $own = $links->get($document->id, collect());

                return [
                    'id' => $document->id,
                    'title' => $document->short_title ?: $document->name,
                    'year' => $document->year === null ? null : (int) $document->year,
                    'end_year' => $document->end_year === null ? null : (int) $document->end_year,
                    'type' => $document->documentType?->name,
                    'profile' => $this->profile($own),
                    'by_recommendation' => $own
                        ->groupBy(fn (object $link) => $recommendationOf[$link->priority_action_id] ?? 0)
                        ->map(fn (Collection $group) => $this->profile($group))
                        ->all(),
                    'by_priority_action' => $own
                        ->groupBy('priority_action_id')
                        ->map(fn (Collection $group) => $this->profile($group))
                        ->all(),
                ];
            })
            ->sortByDesc(fn (array $document) => $document['profile']->total())
            ->values();
    }

    /**
     * Verified quotations of one priority action that are evidence for a kind of opening.
     * Most regressive first for perverse incentives, strongest first otherwise.
     *
     * @return Collection<int, object{id: int, text: string, page: int|null, document_id: int, document: string, year: int|null, score: int|null, score_name: string}>
     */
    public function quotations(int $priorityActionId, OpeningType $openingType, int $limit = 5): Collection
    {
        $scores = $this->scores()->filter(fn (Score $score) => $openingType->isEvidencedBy($score));

        if ($scores->isEmpty()) {
            return collect();
        }

        return $this->assessment->verifiedExtracts()
            ->join('extract_priority_action as link', 'link.extract_id', '=', 'extracts.id')
            ->join('scores', 'scores.id', '=', 'link.score_id')
            ->where('link.priority_action_id', $priorityActionId)
            ->whereIn('link.score_id', $scores->modelKeys())
            ->orderBy('scores.score', $openingType === OpeningType::PerverseIncentive ? 'asc' : 'desc')
            ->orderByDesc('policy_documents.year')
            ->orderBy('extracts.id')
            ->limit($limit)
            ->toBase()
            ->get([
                'extracts.id',
                'extracts.extract as text',
                'extracts.page_number as page',
                'policy_documents.id as document_id',
                DB::raw('coalesce(policy_documents.short_title, policy_documents.name) as document'),
                'policy_documents.year',
                'scores.score',
                'scores.name as score_name',
            ]);
    }
}
