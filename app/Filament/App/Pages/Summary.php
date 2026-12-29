<?php

namespace App\Filament\App\Pages;

use App\Enums\OpeningType;
use App\Exports\AssessmentDataExport\AssessmentExport;
use App\Exports\DocumentSummaryExport\DocumentSummaryExport;
use App\Exports\ExtractByRecommendationExport;
use App\Models\Assessment;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\RecommendedAction;
use App\Models\Statement;
use App\Support\Dashboard\AssessmentSummary;
use App\Support\Dashboard\EntryPointFinder;
use App\Support\Dashboard\ScoreProfile;
use App\Support\Dashboard\ScoreScale;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The summary of an assessment: the openings it shows for moving national policy, the recommended actions the team
 * wrote against them, and the scores behind both, by CFS recommendation, priority action and policy document.
 */
class Summary extends Page
{
    /** Number of quotations shown as evidence for the selected priority action. */
    public const EVIDENCE_LIMIT = 6;

    /** Number of documents shown before "show all". */
    public const DOCUMENT_LIMIT = 12;

    /**
     * The kinds of evidence that can be listed for a priority action, with the scores each one covers.
     *
     * @var array<string, array{label: string, buckets: list<int|string>}>
     */
    public const EVIDENCE = [
        'regressive' => ['label' => 'Perverse incentives', 'buckets' => [-4, -3, -2, -1]],
        'commitments' => ['label' => 'Commitments', 'buckets' => [1, 2]],
        'constraints' => ['label' => 'Constraints', 'buckets' => ['constraint']],
        'strongest' => ['label' => 'Exemplary and operationalized', 'buckets' => [ScoreProfile::EXEMPLARY, 4, 3]],
    ];

    /** Which evidence to open when an entry point of each kind is selected. */
    private const EVIDENCE_FOR_OPENING = [
        'perverse_incentive' => 'regressive',
        'commitment' => 'commitments',
        'constraint' => 'constraints',
        'exemplary' => 'strongest',
    ];

    protected string $view = 'filament.app.pages.summary';

    protected static ?string $navigationLabel = '4. Summary';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::DocumentCheck;

    /** The team is writing its recommended actions: shows the add, edit and delete controls. */
    #[Url]
    public bool $prep = false;

    /** Code of the priority action shown in the detail section. */
    #[Url(as: 'pa')]
    public ?string $selectedPa = null;

    #[Url]
    public string $evidence = 'regressive';

    public bool $allDocuments = false;

    public function selectPa(string $code, ?string $openingType = null): void
    {
        $this->selectedPa = $code;

        if ($openingType !== null && isset(self::EVIDENCE_FOR_OPENING[$openingType])) {
            $this->evidence = self::EVIDENCE_FOR_OPENING[$openingType];
        }
    }

    public function showEvidence(string $kind): void
    {
        if (isset(self::EVIDENCE[$kind])) {
            $this->evidence = $kind;
        }
    }

    public function toggleAllDocuments(): void
    {
        $this->allDocuments = ! $this->allDocuments;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('prep')
                ->label(fn () => $this->prep ? 'Done writing' : 'Write recommended actions')
                ->icon(fn () => $this->prep ? Heroicon::OutlinedCheck : Heroicon::OutlinedPencilSquare)
                ->color(fn () => $this->prep ? 'primary' : 'gray')
                ->action(fn () => $this->prep = ! $this->prep),
            ActionGroup::make([
                Action::make('export-excel')
                    ->label('Export data to Excel')
                    ->action(fn () => Excel::download(new AssessmentExport($this->assessment()), "{$this->assessment()->title} - export.xlsx")),
                Action::make('export-document-summary')
                    ->label('Export document summary by recommendation')
                    ->action(fn () => Excel::download(new DocumentSummaryExport($this->assessment()), "{$this->assessment()->title} - document summary.xlsx")),
                Action::make('export-extracts')
                    ->label('Export extracts')
                    ->action(fn () => Excel::download(new ExtractByRecommendationExport($this->assessment()), "{$this->assessment()->title} - extracts.xlsx")),
            ])
                ->label('Export')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->button(),
        ];
    }

    /**
     * Adds a recommended action. An entry point passes its kind of opening, its priority action or document and a
     * first wording as arguments, so the team starts from the evidence.
     */
    public function addRecommendedAction(): Action
    {
        return Action::make('addRecommended')
            ->label('Add recommended action')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('Add a recommended action')
            ->modalSubmitActionLabel('Add')
            ->fillForm(fn (array $arguments): array => [
                'opening_type' => $arguments['opening_type'] ?? null,
                'title' => $arguments['title'] ?? null,
                'priority_action_id' => $arguments['priority_action_id'] ?? null,
                'policy_document_id' => $arguments['policy_document_id'] ?? null,
            ])
            ->schema($this->recommendedActionForm())
            ->action(function (array $data): void {
                $this->assessment()->recommendedActions()->create([
                    ...$data,
                    'sort_order' => (int) $this->assessment()->recommendedActions()->max('sort_order') + 1,
                ]);
            });
    }

    public function editRecommendedAction(): Action
    {
        return Action::make('editRecommended')
            ->label('Edit')
            ->icon(Heroicon::OutlinedPencil)
            ->link()
            ->modalHeading('Edit recommended action')
            ->fillForm(fn (array $arguments): array => [
                ...$this->recommendedAction($arguments)->only(['title', 'description', 'priority_action_id', 'policy_document_id']),
                'opening_type' => $this->recommendedAction($arguments)->opening_type->value,
            ])
            ->schema($this->recommendedActionForm())
            ->action(fn (array $data, array $arguments) => $this->recommendedAction($arguments)->update($data));
    }

    public function deleteRecommendedAction(): Action
    {
        return Action::make('deleteRecommended')
            ->label('Delete')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->link()
            ->requiresConfirmation()
            ->action(fn (array $arguments) => $this->recommendedAction($arguments)->delete());
    }

    /**
     * Moves a recommended action one place up or down the list.
     */
    public function moveInList(int $id, string $direction): void
    {
        $actions = $this->assessment()->recommendedActions()->get();
        $from = $actions->search(fn (RecommendedAction $action) => $action->id === $id);
        $to = $direction === 'up' ? $from - 1 : $from + 1;

        if ($from === false || ! $actions->has($to)) {
            return;
        }

        $ids = $actions->modelKeys();
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

        foreach ($ids as $position => $actionId) {
            $actions->find($actionId)->update(['sort_order' => $position + 1]);
        }
    }

    /** @return list<Component> */
    private function recommendedActionForm(): array
    {
        return [
            Select::make('opening_type')
                ->label('Kind of opening')
                ->options(collect(OpeningType::cases())->mapWithKeys(fn (OpeningType $type) => [
                    $type->value => "{$type->getLabel()}: {$type->getDescription()}",
                ]))
                ->required(),
            TextInput::make('title')
                ->label('Recommended action')
                ->helperText('One sentence: who should do what.')
                ->required()
                ->maxLength(255),
            Textarea::make('description')
                ->label('Why, and what it builds on')
                ->rows(4),
            Select::make('priority_action_id')
                ->label('Priority action')
                ->options(fn () => $this->assessment()->priorityActions()->ordered()->get()
                    ->mapWithKeys(fn (PriorityAction $action) => [$action->id => "{$action->code} {$action->short_name}"]))
                ->searchable(),
            Select::make('policy_document_id')
                ->label('Policy document it targets')
                ->options(fn () => $this->assessment()->policyDocuments()->orderBy('name')->get()
                    ->mapWithKeys(fn (PolicyDocument $document) => [$document->id => $document->short_title ?: $document->name]))
                ->searchable(),
        ];
    }

    /**
     * The recommended action an action was called for. Only those of the current assessment can be found.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function recommendedAction(array $arguments): RecommendedAction
    {
        return $this->assessment()->recommendedActions()->findOrFail($arguments['id'] ?? null);
    }

    private function assessment(): Assessment
    {
        return Filament::getTenant();
    }

    protected function getViewData(): array
    {
        $assessment = $this->assessment()->loadMissing('jurisdiction');
        $summary = AssessmentSummary::for($assessment);

        $priorityActions = $summary->priorityActions();
        $selected = $priorityActions->firstWhere('code', $this->selectedPa) ?? $priorityActions->first();
        $documents = $summary->documents();
        $years = $documents->pluck('year')->filter();

        return [
            'assessment' => $assessment,
            'scores' => ScoreScale::names(),
            'overall' => $summary->overall(),
            'index' => $summary->index(),
            'quotationCount' => $summary->quotationCount(),
            'recommendations' => $summary->recommendations(),
            'priorityActions' => $priorityActions->groupBy('recommendation_id'),
            'priorityActionCount' => $priorityActions->count(),
            'evidencedCount' => $priorityActions->filter(fn (array $action) => $action['profile']->hasEvidence())->count(),
            'recommendedActions' => $assessment->recommendedActions()->with(['priorityAction', 'policyDocument'])->get(),
            'entryPoints' => (new EntryPointFinder($summary))->all(),
            'openingTypes' => OpeningType::cases(),
            'selected' => $selected,
            'selectedDocuments' => $selected === null ? collect() : $documents
                ->filter(fn (array $document) => isset($document['by_priority_action'][$selected['id']]))
                ->sortByDesc(fn (array $document) => $document['by_priority_action'][$selected['id']]->total())
                ->take(8)
                ->values(),
            'evidenceKinds' => self::EVIDENCE,
            'quotations' => $selected === null
                ? collect()
                : $summary->quotations($selected['id'], self::EVIDENCE[$this->evidence]['buckets'] ?? [], self::EVIDENCE_LIMIT),
            'statements' => $selected === null
                ? collect()
                : Statement::query()->where('priority_action_id', $selected['id'])->with('theme')->limit(5)->get(),
            'documents' => $this->allDocuments ? $documents : $documents->take(self::DOCUMENT_LIMIT),
            'documentCount' => $documents->count(),
            'documentLimit' => self::DOCUMENT_LIMIT,
            'yearRange' => $years->isEmpty() ? null : [$years->min(), $years->max()],
        ];
    }
}
