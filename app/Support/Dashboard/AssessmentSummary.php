<?php

namespace App\Support\Dashboard;

use App\Enums\ScoreGroup;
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
    /** @var Collection<int, object{extract_id: int, priority_action_id: int, policy_document_id: int, bucket: int|string}>|null */
    private ?Collection $links = null;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $priorityActions = null;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $recommendations = null;

    public function __construct(public readonly Assessment $assessment) {}

    public static function for(Assessment $assessment): self
    {
        return new self($assessment);
    }

    /** Every verified quotation and priority action pair of the assessment, with where its score is counted. */
    private function links(): Collection
    {
        return $this->links ??= DB::table('extract_priority_action as link')
            ->join('extracts', 'extracts.id', '=', 'link.extract_id')
            ->join('policy_documents', 'policy_documents.id', '=', 'extracts.policy_document_id')
            ->leftJoin('scores', 'scores.id', '=', 'link.score_id')
            ->where('policy_documents.assessment_id', $this->assessment->getKey())
            ->whereNull('extracts.deleted_at')
            ->where(fn ($query) => $query->where('extracts.verified', true)->orWhere('extracts.automatic', false))
            ->get([
                'link.extract_id',
                'link.priority_action_id',
                'extracts.policy_document_id',
                'scores.group as score_group',
                'scores.score as score_value',
            ])
            ->map(fn (object $row) => (object) [
                'extract_id' => (int) $row->extract_id,
                'priority_action_id' => (int) $row->priority_action_id,
                'policy_document_id' => (int) $row->policy_document_id,
                'bucket' => ScoreProfile::bucket(
                    $row->score_group === null ? null : ScoreGroup::from($row->score_group),
                    $row->score_value === null ? null : (int) $row->score_value,
                ),
            ]);
    }

    /** @param Collection<int, object> $links */
    private function profile(Collection $links): ScoreProfile
    {
        return ScoreProfile::fromBuckets(
            $links->unique(fn (object $link) => "{$link->extract_id}|{$link->bucket}")
                ->countBy('bucket')
                ->map(fn (int $count, int|string $bucket) => [$bucket, $count])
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
        $statements = DB::table('statements')
            ->where('assessment_id', $this->assessment->getKey())
            ->whereNotNull('priority_action_id')
            ->groupBy('priority_action_id')
            ->pluck(DB::raw('count(*)'), 'priority_action_id');

        return $this->priorityActions = $this->assessment->priorityActions()->ordered()->get()
            ->mapWithKeys(function (PriorityAction $action) use ($links, $statements) {
                $own = $links->get($action->id, collect());

                return [$action->id => [
                    'id' => $action->id,
                    'code' => $action->code,
                    'short_name' => $action->short_name ?: $action->name,
                    'name' => $action->name,
                    'recommendation_id' => $action->recommendation_id,
                    'profile' => $this->profile($own),
                    'documents' => $own->unique('policy_document_id')->count(),
                    'statements' => (int) ($statements[$action->id] ?? 0),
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
     * Verified quotations of one priority action that carry one of the given scores, for showing as evidence.
     * Most regressive first when the scores are regressive, strongest first otherwise.
     *
     * @param  list<int|string>  $buckets  places on the scale (-4 to 5) or 'constraint'
     * @return Collection<int, object{id: int, text: string, page: int|null, document_id: int, document: string, year: int|null, score: int|null, score_name: string}>
     */
    public function quotations(int $priorityActionId, array $buckets, int $limit = 5): Collection
    {
        $scores = Score::all()->filter(fn (Score $score) => in_array(ScoreProfile::bucket($score->group, $score->score), $buckets, true));

        if ($scores->isEmpty()) {
            return collect();
        }

        return DB::table('extract_priority_action as link')
            ->join('extracts', 'extracts.id', '=', 'link.extract_id')
            ->join('policy_documents', 'policy_documents.id', '=', 'extracts.policy_document_id')
            ->join('scores', 'scores.id', '=', 'link.score_id')
            ->where('policy_documents.assessment_id', $this->assessment->getKey())
            ->where('link.priority_action_id', $priorityActionId)
            ->whereIn('link.score_id', $scores->modelKeys())
            ->whereNull('extracts.deleted_at')
            ->where(fn ($query) => $query->where('extracts.verified', true)->orWhere('extracts.automatic', false))
            ->orderBy('scores.score', min(array_filter($buckets, 'is_int') ?: [1]) < 0 ? 'asc' : 'desc')
            ->orderByDesc('policy_documents.year')
            ->orderBy('extracts.id')
            ->limit($limit)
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
