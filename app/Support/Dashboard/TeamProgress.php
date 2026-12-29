<?php

namespace App\Support\Dashboard;

use App\Enums\ImportQuotationStatus;
use App\Enums\ImportStatus;
use App\Filament\App\Pages\Summary;
use App\Filament\App\Resources\Extracts\ExtractResource;
use App\Filament\App\Resources\Imports\ImportResource;
use App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource;
use App\Models\Assessment;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The work that is left in one assessment, for the team home page: the progress steps, the outstanding counts,
 * the review work by priority action and the policy documents on a time axis.
 *
 * Words used here:
 * - "to review": an automatic extract that nobody has verified (`automatic = true and verified = false`).
 * - "verified": an extract that is verified or was added by a person (`verified = true or automatic = false`).
 * - "not scored": a verified quotation linked to a priority action without a score on that link.
 * Soft-deleted extracts never count.
 *
 * The state of a progress step comes from two numbers, the work done and the work outstanding:
 * - outstanding work: the step is "current";
 * - nothing outstanding and something done: the step is "done";
 * - nothing outstanding and nothing done: the step is "todo".
 * Then the first step that is not "done" is made "current", so the page always points at what to do next.
 *
 * What counts as done and outstanding for each step:
 * - Add documents: documents added; documents still being processed.
 * - Verify extracts: verified extracts; automatic extracts to review.
 * - Score quotations: scored links between a verified quotation and a priority action; links not scored.
 * - Clear the import review queue (only when the assessment has an import that was not rolled back and did not fail):
 *   the import itself; its quotations that need review.
 * - Write statements: statements written; priority actions with evidence and no statement.
 * - Write recommended actions: recommended actions written; never anything outstanding, so one is enough for "done".
 */
class TeamProgress
{
    /** @var array{documents: int, processing: int, to_review: int, verified: int, scored: int, unscored: int, has_imports: bool, import_review: int, statements: int, missing_statements: int, recommended_actions: int}|null */
    private ?array $counts = null;

    /** @var Collection<int, int>|null */
    private ?Collection $importReview = null;

    private readonly AssessmentSummary $summary;

    public function __construct(public readonly Assessment $assessment, ?AssessmentSummary $summary = null)
    {
        $this->summary = $summary ?? AssessmentSummary::for($assessment);
    }

    public static function for(Assessment $assessment): self
    {
        return new self($assessment);
    }

    /**
     * Who is in the team: members, and invites that nobody has accepted yet.
     *
     * @return array{members: int, pending_invites: int}
     */
    public function team(): array
    {
        return [
            'members' => $this->assessment->members()->count(),
            'pending_invites' => $this->assessment->invites()->count(),
        ];
    }

    /**
     * Every number the steps and the tiles are built from.
     *
     * @return array{documents: int, processing: int, to_review: int, verified: int, scored: int, unscored: int, has_imports: bool, import_review: int, statements: int, missing_statements: int, recommended_actions: int}
     */
    public function counts(): array
    {
        if ($this->counts !== null) {
            return $this->counts;
        }

        $documents = DB::table('policy_documents')
            ->where('assessment_id', $this->assessment->getKey())
            ->selectRaw('count(*) as total, sum(case when processing = 1 then 1 else 0 end) as processing')
            ->first();

        $extracts = DB::table('extracts')
            ->join('policy_documents', 'policy_documents.id', '=', 'extracts.policy_document_id')
            ->where('policy_documents.assessment_id', $this->assessment->getKey())
            ->whereNull('extracts.deleted_at')
            ->selectRaw('count(*) as total, sum(case when extracts.automatic = 1 and extracts.verified = 0 then 1 else 0 end) as to_review')
            ->first();

        $priorityActions = $this->summary->priorityActions();
        $unscored = (int) $priorityActions->sum(fn (PriorityAction $action) => $this->summary->profileOf($action)->unscored);
        $links = (int) $priorityActions->sum(fn (PriorityAction $action) => $this->summary->profileOf($action)->total());

        return $this->counts = [
            'documents' => (int) $documents->total,
            'processing' => (int) $documents->processing,
            'to_review' => (int) $extracts->to_review,
            'verified' => (int) $extracts->total - (int) $extracts->to_review,
            'scored' => $links - $unscored,
            'unscored' => $unscored,
            'has_imports' => $this->liveImports()->exists(),
            'import_review' => (int) $this->importReview()->sum(),
            'statements' => DB::table('statements')->where('assessment_id', $this->assessment->getKey())->count(),
            'missing_statements' => $this->missingStatements()->count(),
            'recommended_actions' => $this->assessment->recommendedActions()->count(),
        ];
    }

    /**
     * The progress steps in the order the work is done.
     *
     * @return list<array{key: string, label: string, state: 'done'|'current'|'todo', detail: string, url: string|null}>
     */
    public function steps(): array
    {
        $counts = $this->counts();

        $steps = [
            [
                'key' => 'documents',
                'label' => 'Add documents',
                'done' => $counts['documents'],
                'outstanding' => $counts['processing'],
                'detail' => match (true) {
                    $counts['documents'] === 0 => 'No documents yet',
                    $counts['processing'] > 0 => $this->plural($counts['documents'], 'document').', '.number_format($counts['processing']).' still processing',
                    default => $this->plural($counts['documents'], 'document').', all processed',
                },
                'url' => PolicyDocumentResource::getUrl('index'),
            ],
            [
                'key' => 'verify',
                'label' => 'Verify extracts',
                'done' => $counts['verified'],
                'outstanding' => $counts['to_review'],
                'detail' => match (true) {
                    $counts['verified'] + $counts['to_review'] === 0 => 'No extracts yet',
                    $counts['to_review'] > 0 => number_format($counts['to_review']).' to review, '.number_format($counts['verified']).' verified',
                    default => number_format($counts['verified']).' verified, none to review',
                },
                'url' => ExtractResource::getUrl('index'),
            ],
            [
                'key' => 'score',
                'label' => 'Score quotations',
                'done' => $counts['scored'],
                'outstanding' => $counts['unscored'],
                'detail' => match (true) {
                    $counts['scored'] + $counts['unscored'] === 0 => 'No verified quotations yet',
                    $counts['unscored'] > 0 => number_format($counts['unscored']).' of '.number_format($counts['scored'] + $counts['unscored']).' not scored',
                    default => 'All '.number_format($counts['scored']).' scored',
                },
                'url' => ExtractResource::getUrl('index'),
            ],
        ];

        if ($counts['has_imports']) {
            $steps[] = [
                'key' => 'import_review',
                'label' => 'Clear the import review queue',
                'done' => 1,
                'outstanding' => $counts['import_review'],
                'detail' => $counts['import_review'] > 0
                    ? $this->plural($counts['import_review'], 'imported quotation').' to review'
                    : 'Nothing left to review',
                'url' => $this->importReviewUrl(),
            ];
        }

        $steps[] = [
            'key' => 'statements',
            'label' => 'Write statements',
            'done' => $counts['statements'],
            'outstanding' => $counts['missing_statements'],
            'detail' => $this->plural($counts['statements'], 'statement')
                .($counts['missing_statements'] > 0 ? ', '.$this->plural($counts['missing_statements'], 'priority action').' with evidence and no statement' : ''),
            'url' => ExtractResource::getUrl('index'),
        ];

        $steps[] = [
            'key' => 'recommended_actions',
            'label' => 'Write recommended actions',
            'done' => $counts['recommended_actions'],
            'outstanding' => 0,
            'detail' => $counts['recommended_actions'] > 0 ? number_format($counts['recommended_actions']).' written' : 'None written yet',
            'url' => Summary::getUrl(['prep' => 1]),
        ];

        $nextFound = false;

        return array_map(function (array $step) use (&$nextFound): array {
            $state = match (true) {
                $step['outstanding'] > 0 => 'current',
                $step['done'] > 0 => 'done',
                default => 'todo',
            };

            if ($state !== 'done' && ! $nextFound) {
                $state = 'current';
                $nextFound = true;
            }

            return [
                'key' => $step['key'],
                'label' => $step['label'],
                'state' => $state,
                'detail' => $step['detail'],
                'url' => $step['url'],
            ];
        }, $steps);
    }

    /**
     * The outstanding work as numbers for the stat tiles. The import queue is listed only when there is an import,
     * documents in processing only while there are some.
     *
     * @return list<array{key: string, count: int, label: string}>
     */
    public function outstanding(): array
    {
        $counts = $this->counts();

        return array_values(array_filter([
            ['key' => 'to_review', 'count' => $counts['to_review'], 'label' => 'automatic extracts to review'],
            ['key' => 'unscored', 'count' => $counts['unscored'], 'label' => 'verified quotations without a score'],
            $counts['has_imports'] ? ['key' => 'import_review', 'count' => $counts['import_review'], 'label' => 'imported quotations to review'] : null,
            ['key' => 'missing_statements', 'count' => $counts['missing_statements'], 'label' => 'priority actions with evidence but no statement'],
            $counts['processing'] > 0 ? ['key' => 'processing', 'count' => $counts['processing'], 'label' => 'documents still processing'] : null,
        ]));
    }

    /**
     * Priority actions that still have extracts to review or quotations to score, most outstanding first.
     * The link opens the extracts list on the tab of that priority action.
     *
     * @return Collection<int, array{id: int, code: string, short_name: string, to_review: int, unscored: int, url: string}>
     */
    public function byPriorityAction(): Collection
    {
        $toReview = DB::table('extract_priority_action as link')
            ->join('extracts', 'extracts.id', '=', 'link.extract_id')
            ->join('policy_documents', 'policy_documents.id', '=', 'extracts.policy_document_id')
            ->where('policy_documents.assessment_id', $this->assessment->getKey())
            ->whereNull('extracts.deleted_at')
            ->where('extracts.automatic', true)
            ->where('extracts.verified', false)
            ->groupBy('link.priority_action_id')
            ->pluck(DB::raw('count(*)'), 'link.priority_action_id');

        return $this->summary->priorityActions()
            ->toBase()
            ->map(fn (PriorityAction $action) => [
                'id' => $action->id,
                'code' => $action->code,
                'short_name' => $action->display_name,
                'to_review' => (int) ($toReview[$action->id] ?? 0),
                'unscored' => $this->summary->profileOf($action)->unscored,
                'url' => ExtractResource::getUrl('index', ['tab' => $action->id]),
            ])
            ->filter(fn (array $row) => $row['to_review'] + $row['unscored'] > 0)
            ->sortByDesc(fn (array $row) => $row['to_review'] + $row['unscored'])
            ->values();
    }

    /**
     * Priority actions that have verified quotations and no statement, in their usual order.
     *
     * @return Collection<int, array{id: int, code: string, short_name: string}>
     */
    public function missingStatements(): Collection
    {
        return $this->summary->priorityActionsWithEvidence()
            ->toBase()
            ->filter(fn (PriorityAction $action) => $action->statements_count === 0)
            ->map(fn (PriorityAction $action) => ['id' => $action->id, 'code' => $action->code, 'short_name' => $action->display_name])
            ->values();
    }

    /**
     * The policy documents on a time axis, oldest first. A document runs from its year to its end year, or to the
     * current year when it has no end year. It is "expired" when it ended before the assessment year. The axis runs
     * from the decade before the oldest document to the decade after the latest year shown. Documents without a
     * year cannot be drawn and are only counted.
     *
     * @return array{from: int, to: int, assessment_year: int, ticks: list<int>, documents: list<array{id: int, title: string, year: int, end_year: int|null, end: int, expired: bool}>, without_year: int}
     */
    public function timeline(): array
    {
        $currentYear = (int) now()->year;
        $assessmentYear = (int) ($this->assessment->year ?: $currentYear);

        [$dated, $undated] = $this->summary->documents()->toBase()->partition(fn (PolicyDocument $document) => $document->year !== null);

        $documents = $dated
            ->map(fn (PolicyDocument $document) => [
                'id' => $document->id,
                'title' => $document->display_title,
                'year' => $document->year,
                'end_year' => $document->end_year,
                'end' => max($document->year, $document->end_year ?? $currentYear),
                'expired' => $document->end_year !== null && $document->end_year < $assessmentYear,
            ])
            ->sortBy([['year', 'asc'], ['title', 'asc']])
            ->values();

        $from = intdiv(min($documents->min('year') ?? $assessmentYear, $assessmentYear), 10) * 10;
        $to = (int) ceil(max($documents->max('end') ?? $assessmentYear, $assessmentYear, $currentYear) / 10) * 10;

        if ($to <= $from) {
            $to = $from + 10;
        }

        $tickStep = 10 * (int) ceil(($to - $from) / 10 / 8);

        return [
            'from' => $from,
            'to' => $to,
            'assessment_year' => $assessmentYear,
            'ticks' => range($from, $to, $tickStep),
            'documents' => $documents->all(),
            'without_year' => $undated->count(),
        ];
    }

    /** The import with the most quotations to review, else the list of imports. */
    private function importReviewUrl(): string
    {
        $importId = $this->importReview()->sortDesc()->keys()->first();

        return $importId
            ? ImportResource::getUrl('view', ['record' => $importId])
            : ImportResource::getUrl('index');
    }

    /**
     * Staged quotations that still need review, by import. Rolled back and failed imports are left out.
     *
     * @return Collection<int, int> [import id => number of quotations]
     */
    private function importReview(): Collection
    {
        return $this->importReview ??= DB::table('import_quotations')
            ->whereIn('import_id', $this->liveImports()->select('id'))
            ->where('status', ImportQuotationStatus::NeedsReview->value)
            ->groupBy('import_id')
            ->pluck(DB::raw('count(*)'), 'import_id')
            ->map(fn (mixed $count) => (int) $count);
    }

    /** The imports of the assessment that were not rolled back and did not fail. */
    private function liveImports(): Builder
    {
        return DB::table('imports')
            ->where('assessment_id', $this->assessment->getKey())
            ->whereNotIn('status', [ImportStatus::RolledBack->value, ImportStatus::Failed->value]);
    }

    private function plural(int $count, string $noun): string
    {
        return number_format($count).' '.str($noun)->plural($count);
    }
}
