<?php

namespace App\Support\Dashboard;

use App\Enums\OpeningType;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Score;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The scored evidence of one assessment, for the dashboards. It gives the priority actions, CFS recommendations and
 * policy documents as models, and the scores of any of them as a ScoreProfile: `$summary->profileOf($priorityAction)`.
 * Only verified quotations count (verified, or added by a person).
 *
 * A quotation linked to several priority actions counts once for each of them, and once in a recommendation, a
 * document or the whole assessment for each distinct score it carries there.
 */
class AssessmentSummary
{
    /** @var Collection<int, object{extract_id: int, priority_action_id: int, recommendation_id: int|null, policy_document_id: int, score: Score|null, place: int|null}>|null */
    private ?Collection $links = null;

    /** @var array<string, Collection<int, Collection<int, object>>> the links grouped by one of their columns */
    private array $linksBy = [];

    /** @var array<string, ScoreProfile> */
    private array $profiles = [];

    /** @var Collection<int, Score>|null */
    private ?Collection $scores = null;

    /** @var EloquentCollection<int, PriorityAction>|null */
    private ?EloquentCollection $priorityActions = null;

    /** @var EloquentCollection<int, Recommendation>|null */
    private ?EloquentCollection $recommendations = null;

    /** @var EloquentCollection<int, PolicyDocument>|null */
    private ?EloquentCollection $documents = null;

    public function __construct(public readonly Assessment $assessment) {}

    public static function for(Assessment $assessment): self
    {
        return new self($assessment);
    }

    /**
     * The assessment's own priority actions by id, in order, each with its `statements_count`.
     * All of them, or those under one recommendation.
     *
     * @return EloquentCollection<int, PriorityAction>
     */
    public function priorityActions(?Recommendation $recommendation = null): EloquentCollection
    {
        $this->priorityActions ??= $this->assessment->priorityActions()
            ->ordered()
            ->withCount('statements')
            ->get()
            ->keyBy('id');

        return $recommendation === null
            ? $this->priorityActions
            : $this->priorityActions->where('recommendation_id', $recommendation->getKey());
    }

    /**
     * The priority actions that have at least one verified quotation.
     *
     * @return EloquentCollection<int, PriorityAction>
     */
    public function priorityActionsWithEvidence(?Recommendation $recommendation = null): EloquentCollection
    {
        return $this->priorityActions($recommendation)
            ->filter(fn (PriorityAction $priorityAction) => $this->profileOf($priorityAction)->hasEvidence());
    }

    /**
     * The five CFS recommendations by id.
     *
     * @return EloquentCollection<int, Recommendation>
     */
    public function recommendations(): EloquentCollection
    {
        return $this->recommendations ??= Recommendation::query()->orderBy('id')->get()->keyBy('id');
    }

    /**
     * Every policy document of the assessment, most evidence first.
     *
     * @return EloquentCollection<int, PolicyDocument>
     */
    public function documents(): EloquentCollection
    {
        return $this->documents ??= $this->assessment->policyDocuments()
            ->with('documentType')
            ->get()
            ->sortByDesc(fn (PolicyDocument $document) => $this->profileOf($document)->total())
            ->values();
    }

    /** The scores of every verified quotation in the assessment. */
    public function overall(): ScoreProfile
    {
        return $this->profiles['overall'] ??= $this->profile($this->links());
    }

    /**
     * The scores of the verified quotations of a priority action, a recommendation or a policy document. With
     * `$within`, only those the subject shares with it: `profileOf($document, $recommendation)` scores a
     * recommendation from the quotations of one document.
     */
    public function profileOf(
        PriorityAction|Recommendation|PolicyDocument $subject,
        PriorityAction|Recommendation|PolicyDocument|null $within = null,
    ): ScoreProfile {
        $key = $subject::class.$subject->getKey().'|'.($within === null ? '' : $within::class.$within->getKey());

        return $this->profiles[$key] ??= $this->profile($this->linksOf($subject, $within));
    }

    /**
     * Number of policy documents with a verified quotation for a priority action or a recommendation. With
     * `$isEvidence`, only the quotations whose score passes the test are counted.
     *
     * @param  (Closure(Score): bool)|null  $isEvidence
     */
    public function documentCountOf(PriorityAction|Recommendation $subject, ?Closure $isEvidence = null): int
    {
        $links = $this->linksOf($subject);

        if ($isEvidence !== null) {
            $links = $links->filter(fn (object $link) => $link->score !== null && $isEvidence($link->score));
        }

        return $links->unique('policy_document_id')->count();
    }

    /** Number of priority actions a policy document has a verified quotation for. */
    public function priorityActionCountOf(PolicyDocument $document): int
    {
        return $this->linksOf($document)->unique('priority_action_id')->count();
    }

    /** Number of verified quotations linked to a priority action. */
    public function quotationCount(): int
    {
        return $this->links()->unique('extract_id')->count();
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

        return round($recommendations->avg(fn (Recommendation $recommendation) => $this->profileOf($recommendation)->score()), 1);
    }

    /**
     * Verified quotations of one priority action that are evidence for a kind of opening, each with its policy
     * document and, as `score`, the score it carries for this priority action.
     * Most regressive first for perverse incentives, strongest first otherwise.
     *
     * @return EloquentCollection<int, Extract>
     */
    public function quotations(PriorityAction $priorityAction, OpeningType $openingType, int $limit = 5): EloquentCollection
    {
        $scores = $this->scores()->filter(fn (Score $score) => $openingType->isEvidencedBy($score));

        if ($scores->isEmpty()) {
            return new EloquentCollection;
        }

        return $this->assessment->verifiedExtracts()
            ->with('policyDocument')
            ->join('extract_priority_action as link', 'link.extract_id', '=', 'extracts.id')
            ->join('scores', 'scores.id', '=', 'link.score_id')
            ->where('link.priority_action_id', $priorityAction->getKey())
            ->whereIn('link.score_id', $scores->modelKeys())
            ->orderBy('scores.score', $openingType === OpeningType::PerverseIncentive ? 'asc' : 'desc')
            ->orderByDesc('policy_documents.year')
            ->orderBy('extracts.id')
            ->limit($limit)
            ->get(['extracts.*', 'link.score_id'])
            ->each(fn (Extract $extract) => $extract->setRelation('score', $scores->get($extract->score_id)));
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
                    'recommendation_id' => $this->priorityActions()->get($row->priority_action_id)?->recommendation_id,
                    'policy_document_id' => (int) $row->policy_document_id,
                    'score' => $score,
                    'place' => $score?->scalePlace(),
                ];
            });
    }

    /**
     * @return Collection<int, object> the links of the subject, or only those it shares with `$within`
     */
    private function linksOf(
        PriorityAction|Recommendation|PolicyDocument $subject,
        PriorityAction|Recommendation|PolicyDocument|null $within = null,
    ): Collection {
        $column = $this->linkColumn($subject);
        $this->linksBy[$column] ??= $this->links()->groupBy($column);

        $links = $this->linksBy[$column]->get($subject->getKey(), collect());

        return $within === null
            ? $links
            : $links->where($this->linkColumn($within), $within->getKey());
    }

    private function linkColumn(PriorityAction|Recommendation|PolicyDocument $subject): string
    {
        return match (true) {
            $subject instanceof PriorityAction => 'priority_action_id',
            $subject instanceof Recommendation => 'recommendation_id',
            $subject instanceof PolicyDocument => 'policy_document_id',
        };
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
}
