<?php

namespace App\Filament\App\Resources\Imports\RelationManagers;

use App\Enums\ImportCodeTarget;
use App\Enums\ImportQuotationStatus;
use App\Enums\ImportStatus;
use App\Filament\App\Resources\Imports\ImportResource;
use App\Filament\App\Resources\Imports\Pages\ViewImport;
use App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource;
use App\Imports\Build\ImportReviewer;
use App\Models\Import;
use App\Models\ImportQuotation;
use App\Models\Score;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Attributes\On;
use LogicException;

/**
 * The review queue (spec 8): the quotations that need a person. Those without an extract wait for the priority
 * actions and scores to be paired, or for a skip. Those with an extract wait for a look at the highlight. Open to every
 * member of the assessment.
 */
class ReviewQueueRelationManager extends RelationManager
{
    /** Rendered with the page, not in a second request when the tab is opened. */
    protected static bool $isLazy = false;

    protected static string $relationship = 'quotations';

    protected static ?string $title = 'Review queue';

    /** Blocking flags in the order of the spec. */
    private const BLOCKING = ['score_conflict', 'score_and_constraint', 'no_priority_action'];

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $pageClass === ViewImport::class
            && ImportResource::userCanReview()
            && $ownerRecord instanceof Import
            // Filament checks this on every request of a table that is already on the page and answers 403 when it turns
            // false. So the queue is hidden only in the statuses that come before the build, which an import never goes back to.
            && ! in_array($ownerRecord->status, [ImportStatus::Uploaded, ImportStatus::Parsing, ImportStatus::AwaitingMapping], true);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    #[On('import-mapping-changed')]
    public function onChanged(): void {}

    /** The import as it is now in the database. */
    private function import(): Import
    {
        /** @var Import $owner */
        $owner = $this->getOwnerRecord();

        return Import::findOrFail($owner->getKey());
    }

    private function canReview(): bool
    {
        return ImportResource::userCanReview() && $this->import()->status === ImportStatus::AwaitingReview;
    }

    /** @param  callable(ImportReviewer): void  $do */
    private function run(callable $do, string $done): void
    {
        try {
            $do(app(ImportReviewer::class));
        } catch (AuthorizationException|LogicException|InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        $this->dispatch('import-mapping-changed');
        Notification::make()->title($done)->success()->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['importDocument', 'codes'])->orderBy('import_document_id')->orderBy('start_page')->orderBy('id'))
            ->defaultPaginationPageOption(25)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [ImportQuotationStatus::NeedsReview->value, ImportQuotationStatus::Resolved->value]))
            ->filters([
                SelectFilter::make('status')->options([
                    ImportQuotationStatus::NeedsReview->value => 'Needs review',
                    ImportQuotationStatus::Resolved->value => 'Resolved',
                ])->default(ImportQuotationStatus::NeedsReview->value),
                SelectFilter::make('kind')->label('Kind')->options(['blocking' => 'No extract yet (needs a decision)', 'highlight' => 'Extract exists (check the highlight)'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'blocking' => $query->whereNull('extract_id'),
                        'highlight' => $query->whereNotNull('extract_id'),
                        default => $query,
                    }),
                SelectFilter::make('flag')->label('Flag')->options(array_combine(
                    [...self::BLOCKING, 'anchor_approximate', 'anchor_page_only', 'page_count_mismatch'],
                    [...self::BLOCKING, 'anchor_approximate', 'anchor_page_only', 'page_count_mismatch'],
                ))->query(fn (Builder $query, array $data) => ($data['value'] ?? null) ? $query->whereJsonContains('flags', $data['value']) : $query),
                SelectFilter::make('import_document_id')->label('Document')
                    ->options(fn (): array => $this->import()->documents()->whereHas('quotations', fn ($q) => $q->whereIn('status', ['needs_review', 'resolved']))->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->columns([
                TextColumn::make('text')->label('Quotation')->limit(160)->wrap()->tooltip(fn (ImportQuotation $r): string => $r->text)
                    ->description(fn (ImportQuotation $r): ?string => $r->comment ? 'Atlas comment: '.$r->comment : null),
                TextColumn::make('importDocument.name')->label('Document')->wrap(),
                TextColumn::make('pages')->label('Page')->state(fn (ImportQuotation $r): string => $r->spansPages() ? "{$r->start_page}-{$r->end_page}" : (string) $r->start_page),
                TextColumn::make('codes_list')->label('Atlas codes')->wrap()
                    ->state(fn (ImportQuotation $r): string => $r->codes->where('target_type', '!=', ImportCodeTarget::Ignore)->pluck('name')->implode(', ')),
                TextColumn::make('flags')->badge()->color(fn (string $state): string => in_array($state, self::BLOCKING, true) ? 'danger' : 'warning'),
                TextColumn::make('anchor_tier')->label('Highlight')->badge()->placeholder('')
                    ->tooltip(fn (ImportQuotation $r): ?string => match ($r->anchor_tier) {
                        'page_only' => 'The text was not found on the page (often a table whose cells are in a different order). The extract belongs to the page but nothing is highlighted. Check the page, then accept it.',
                        'approximate' => 'Only part of the text was found, so the highlight may be too wide or too short.',
                        default => null,
                    }),
                TextColumn::make('status')->badge(),
            ])
            ->recordActions([
                Action::make('resolve')
                    ->label('Pair and import')
                    ->icon('heroicon-o-check')
                    ->visible(fn (ImportQuotation $r): bool => ImportReviewer::isBlocking($r) && $this->canReview())
                    ->authorize(fn (): bool => $this->canReview())
                    ->modalHeading('Pair priority actions with scores')
                    ->modalDescription(fn (ImportQuotation $r): string => 'Atlas coded this quotation with: '.$r->codes->where('target_type', '!=', ImportCodeTarget::Ignore)->pluck('name')->implode(', ').'. Choose the priority actions it belongs to and the score of each.')
                    ->fillForm(fn (ImportQuotation $r): array => ['pairs' => $this->suggestedPairs($r)])
                    ->schema([
                        Repeater::make('pairs')->label('Priority actions')->minItems(1)->addActionLabel('Add a priority action')->schema([
                            Select::make('priority_action_id')->label('Priority action')->required()->searchable()->distinct()
                                ->options(fn (): array => $this->import()->assessmentPriorityActions()->orderBy('code')->get()->mapWithKeys(fn ($a): array => [$a->id => $a->code.' '.$a->short_name])->all()),
                            Select::make('score_id')->label('Score')->placeholder('No score')
                                ->options(fn (): array => Score::orderBy('score')->get()->mapWithKeys(fn (Score $s): array => [$s->id => $s->score.' '.($s->name ?? '')])->all()),
                        ])->columns(2),
                    ])
                    ->action(function (array $data, ImportQuotation $record): void {
                        $scores = [];
                        foreach ($data['pairs'] as $pair) {
                            $scores[(int) $pair['priority_action_id']] = $pair['score_id'] !== null ? (int) $pair['score_id'] : null;
                        }
                        $this->run(fn (ImportReviewer $r) => $r->resolve($record, $scores, $this->user()), 'The extract was created');
                    }),
                Action::make('accept')
                    ->label('Accept')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (ImportQuotation $r): bool => $r->status === ImportQuotationStatus::NeedsReview && $r->extract_id !== null && $this->canReview())
                    ->authorize(fn (): bool => $this->canReview())
                    ->action(fn (ImportQuotation $record) => $this->run(fn (ImportReviewer $r) => $r->accept($record, $this->user()), 'Accepted')),
                Action::make('open')
                    ->label('Open document')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->visible(fn (ImportQuotation $r): bool => $r->importDocument->policy_document_id !== null)
                    ->url(fn (ImportQuotation $r): string => PolicyDocumentResource::getUrl('review', ['record' => $r->importDocument->policy_document_id]), shouldOpenInNewTab: true),
                Action::make('skip')
                    ->label(fn (ImportQuotation $r): string => $r->extract_id !== null ? 'Remove extract' : 'Skip')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (ImportQuotation $r): bool => $r->status === ImportQuotationStatus::NeedsReview && $this->canReview())
                    ->authorize(fn (): bool => $this->canReview())
                    ->requiresConfirmation()
                    ->modalDescription(fn (ImportQuotation $r): string => $r->extract_id !== null ? 'The extract is deleted and the quotation is left out of the import.' : 'The quotation is left out of the import.')
                    ->action(fn (ImportQuotation $record) => $this->run(fn (ImportReviewer $r) => $r->skip($record, $this->user()), 'The quotation was left out')),
            ])
            ->toolbarActions([
                BulkAction::make('acceptSelected')
                    ->label('Accept selected')
                    ->icon('heroicon-o-check')
                    ->authorize(fn (): bool => $this->canReview())
                    ->visible(fn (): bool => $this->canReview())
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        /** @var Collection<int, ImportQuotation> $records */
                        $count = 0;
                        foreach ($records as $record) {
                            if ($record->status === ImportQuotationStatus::NeedsReview && $record->extract_id !== null) {
                                try {
                                    app(ImportReviewer::class)->accept($record, $this->user());
                                    $count++;
                                } catch (LogicException) {
                                    // changed by someone else in the meantime
                                }
                            }
                        }
                        $this->dispatch('import-mapping-changed');
                        Notification::make()->title("{$count} accepted")->success()->send();
                    }),
            ])
            ->headerActions([
                Action::make('acceptAll')
                    ->label('Accept all that already have an extract')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (): bool => $this->canReview())
                    ->authorize(fn (): bool => $this->canReview())
                    ->requiresConfirmation()
                    ->modalDescription('Every extract that only waits for a look at its highlight is accepted, on all pages of this table. Quotations that need a decision are not touched.')
                    ->action(function (): void {
                        try {
                            $n = app(ImportReviewer::class)->acceptAll($this->import(), $this->user());
                        } catch (AuthorizationException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            return;
                        }
                        $this->dispatch('import-mapping-changed');
                        Notification::make()->title("{$n} extracts accepted")->success()->send();
                    }),
            ])
            ->emptyStateHeading('Nothing to review')
            ->emptyStateDescription('No quotation needs a person.');
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * The pairing to start from: the priority actions Atlas coded, and the score when there is only one.
     *
     * @return list<array{priority_action_id: int, score_id: int|null}>
     */
    private function suggestedPairs(ImportQuotation $quotation): array
    {
        $actions = $quotation->codes->where('target_type', ImportCodeTarget::PriorityAction)->pluck('priority_action_id')->filter()->unique()->values();
        $scores = $quotation->codes->whereIn('target_type', [ImportCodeTarget::Score, ImportCodeTarget::Constraint])->pluck('score_id')->filter()->unique()->values();
        $score = $scores->count() === 1 ? (int) $scores->first() : null;

        return $actions->map(fn ($id): array => ['priority_action_id' => (int) $id, 'score_id' => $score])->all();
    }
}
