<?php

namespace App\Filament\App\Pages;

use App\Enums\OpeningType;
use App\Exports\AssessmentDataExport\AssessmentExport;
use App\Exports\DocumentSummaryExport\DocumentSummaryExport;
use App\Exports\ExtractByRecommendationExport;
use App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\RecommendedAction;
use App\Models\Statement;
use App\Support\Dashboard\AssessmentSummary;
use App\Support\Dashboard\EntryPoint;
use App\Support\Dashboard\EntryPointFinder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The summary of an assessment: the openings it shows for moving national policy, the recommended actions the team
 * wrote against them, and the scores behind both, by CFS recommendation, priority action and policy document.
 *
 * The recommended actions are the only thing the page writes. They are listed in a table, and every way of changing
 * them (add, edit, delete, reorder) asks canEditRecommendedActions() first.
 */
class Summary extends Page implements HasTable
{
    use InteractsWithTable;

    /** Number of quotations shown as evidence for the selected priority action. */
    public const EVIDENCE_LIMIT = 6;

    /** Number of documents shown for the selected priority action. */
    public const SELECTED_DOCUMENT_LIMIT = 8;

    /** Number of statements shown for the selected priority action. */
    public const STATEMENT_LIMIT = 5;

    /** Number of documents shown before "show all". */
    public const DOCUMENT_LIMIT = 12;

    protected string $view = 'filament.app.pages.summary';

    protected static ?string $navigationLabel = '4. Summary';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::DocumentCheck;

    /** The team is writing its recommended actions: shows the add, edit, delete and reorder controls. */
    #[Url]
    public bool $prep = false;

    /** Code of the priority action shown in the detail section. The first one when empty or unknown. */
    #[Url(as: 'pa')]
    public ?string $selectedPriorityActionCode = null;

    /**
     * The kind of opening the reader chose to list quotations of for the selected priority action. While it is
     * null, the kind with the most quotations is listed: see shownEvidence(). A value in the address that is not
     * a kind of opening also ends up null, instead of failing the page.
     */
    #[Url]
    public ?OpeningType $evidence = null;

    public bool $allDocuments = false;

    /**
     * Whether the recommended actions can be changed now. Every write on the page checks this, so it is the one
     * place to add a permission check when some users get read-only access.
     */
    public function canEditRecommendedActions(): bool
    {
        return $this->prep;
    }

    public function selectPriorityAction(string $code, ?string $openingType = null): void
    {
        $this->selectedPriorityActionCode = $code;
        $this->evidence = null;

        if ($openingType !== null) {
            $this->showEvidence($openingType);
        }
    }

    public function showEvidence(string $openingType): void
    {
        $openingType = OpeningType::tryFrom($openingType);

        if (in_array($openingType, OpeningType::withQuotations(), true)) {
            $this->evidence = $openingType;
        }
    }

    #[Computed]
    public function summary(): AssessmentSummary
    {
        return AssessmentSummary::for($this->assessment());
    }

    /**
     * Entry points by kind of opening, strongest first.
     *
     * @return array<string, Collection<int, EntryPoint>>
     */
    #[Computed]
    public function entryPoints(): array
    {
        return (new EntryPointFinder($this->summary))->all();
    }

    #[Computed]
    public function selectedPriorityAction(): ?PriorityAction
    {
        $priorityActions = $this->summary->priorityActions();

        return $priorityActions->firstWhere('code', $this->selectedPriorityActionCode) ?? $priorityActions->first();
    }

    /**
     * The documents with the most evidence for the selected priority action.
     *
     * @return EloquentCollection<int, PolicyDocument>
     */
    #[Computed]
    public function selectedDocuments(): EloquentCollection
    {
        $selected = $this->selectedPriorityAction;

        return $this->summary->documents()
            ->filter(fn (PolicyDocument $document) => $this->summary->profileOf($document, $selected)->hasEvidence())
            ->sortByDesc(fn (PolicyDocument $document) => $this->summary->profileOf($document, $selected)->total())
            ->take(self::SELECTED_DOCUMENT_LIMIT)
            ->values();
    }

    /**
     * The kind of opening whose quotations are listed for the selected priority action: the one the reader chose,
     * or else the one with the most quotations. Kinds with as many quotations go to the strongest evidence.
     */
    #[Computed]
    public function shownEvidence(): OpeningType
    {
        if ($this->evidence !== null) {
            return $this->evidence;
        }

        $profile = $this->summary->profileOf($this->selectedPriorityAction);

        return collect(OpeningType::withQuotations())
            ->reverse()
            ->sortByDesc(fn (OpeningType $openingType) => $openingType->evidenceCountIn($profile))
            ->first();
    }

    /**
     * The quotations of the selected priority action that are evidence for the kind of opening shown.
     *
     * @return EloquentCollection<int, Extract>
     */
    #[Computed]
    public function quotations(): EloquentCollection
    {
        return $this->summary->quotations($this->selectedPriorityAction, $this->shownEvidence, self::EVIDENCE_LIMIT);
    }

    /**
     * The first statements the team wrote for the selected priority action.
     *
     * @return EloquentCollection<int, Statement>
     */
    #[Computed]
    public function statements(): EloquentCollection
    {
        return $this->selectedPriorityAction->statements()->with('theme')->limit(self::STATEMENT_LIMIT)->get();
    }

    /**
     * The documents of the documents by recommendations table: those with the most evidence, or all of them.
     *
     * @return EloquentCollection<int, PolicyDocument>
     */
    #[Computed]
    public function documents(): EloquentCollection
    {
        $documents = $this->summary->documents();

        return $this->allDocuments ? $documents : $documents->take(self::DOCUMENT_LIMIT);
    }

    public function table(Table $table): Table
    {
        return $table
            ->relationship(fn (): HasMany => $this->assessment()->recommendedActions())
            ->columns([
                Split::make([
                    TextColumn::make('position')
                        ->rowIndex()
                        ->badge()
                        ->color('gray')
                        ->grow(false),
                    Stack::make([
                        TextColumn::make('opening_type')
                            ->badge(),
                        TextColumn::make('title')
                            ->weight(FontWeight::Medium)
                            ->wrap(),
                        TextColumn::make('description')
                            ->wrap(),
                        TextColumn::make('priorityAction.code')
                            ->formatStateUsing(fn (RecommendedAction $record): string => "PA {$record->priorityAction->code} · {$record->priorityAction->display_name}")
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->tooltip('Show the evidence for this priority action')
                            ->action(fn (RecommendedAction $record) => $this->selectPriorityAction($record->priorityAction->code, $record->opening_type->value)),
                        TextColumn::make('policyDocument.display_title')
                            ->prefix('Targets: ')
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->url(fn (RecommendedAction $record): ?string => $record->policyDocument
                                ? PolicyDocumentResource::getUrl('review', ['record' => $record->policyDocument])
                                : null),
                    ])->space(1),
                ]),
            ])
            ->contentGrid(['md' => 2])
            ->recordActions([
                EditAction::make()
                    ->modalHeading('Edit recommended action')
                    ->schema($this->recommendedActionForm())
                    ->visible(fn (): bool => $this->canEditRecommendedActions()),
                DeleteAction::make()
                    ->visible(fn (): bool => $this->canEditRecommendedActions()),
            ])
            ->reorderable('sort_order', fn (): bool => $this->canEditRecommendedActions())
            ->reorderRecordsTriggerAction(fn (Action $action): Action => $action->hidden())
            ->paginated(false)
            ->emptyStateHeading('No recommended actions have been written yet')
            ->emptyStateDescription(fn (): ?string => $this->canEditRecommendedActions()
                ? null
                : 'Choose "Write recommended actions" to add them, starting from the openings found in the evidence.');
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
            ->visible(fn (): bool => $this->canEditRecommendedActions())
            ->fillForm(fn (array $arguments): array => Arr::only($arguments, ['opening_type', 'title', 'priority_action_id', 'policy_document_id']))
            ->schema($this->recommendedActionForm())
            ->action(function (array $data): void {
                $this->assessment()->recommendedActions()->create([
                    ...$data,
                    'sort_order' => (int) $this->assessment()->recommendedActions()->max('sort_order') + 1,
                ]);
            });
    }

    /**
     * Switches dragging the recommended actions into order on and off. It stands in for the reorder button of the
     * table, which sits in a toolbar of its own that the page hides.
     */
    public function reorderRecommendedActionsAction(): Action
    {
        return Action::make('reorderRecommendedActions')
            ->label(fn (): string => $this->isTableReordering() ? 'Done reordering' : 'Reorder')
            ->icon(fn (): Heroicon => $this->isTableReordering() ? Heroicon::OutlinedCheck : Heroicon::OutlinedArrowsUpDown)
            ->color('gray')
            ->visible(fn (): bool => $this->canEditRecommendedActions() && $this->assessment()->recommendedActions()->count() > 1)
            ->action(fn () => $this->toggleTableReordering());
    }

    /** @return list<Component> */
    private function recommendedActionForm(): array
    {
        return [
            Select::make('opening_type')
                ->label('Kind of opening')
                ->options(OpeningType::class)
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
                ->options(fn () => $this->summary->priorityActions()
                    ->mapWithKeys(fn (PriorityAction $priorityAction) => [$priorityAction->id => "{$priorityAction->code} {$priorityAction->display_name}"]))
                ->searchable(),
            Select::make('policy_document_id')
                ->label('Policy document it targets')
                ->options(fn () => $this->assessment()->policyDocuments()->orderBy('name')->get()->pluck('display_title', 'id'))
                ->searchable(),
        ];
    }

    private function assessment(): Assessment
    {
        return Filament::getTenant();
    }

    protected function getViewData(): array
    {
        return [
            'assessment' => $this->assessment()->loadMissing('jurisdiction'),
            'summary' => $this->summary,
        ];
    }
}
