<?php

namespace App\Filament\App\Resources\Imports\RelationManagers;

use App\Filament\App\Resources\Imports\RelationManagers\Concerns\ChangesImportMapping;
use App\Imports\Mapping\MappingPlan;
use App\Imports\Mapping\MappingPlanner;
use App\Models\PriorityAction;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The assessment's priority actions today, and what confirming the mapping does with each. The ones that no code
 * uses are removed, unless the person keeps them. Actions with extracts, statements or themes always stay.
 */
class PriorityActionsRelationManager extends RelationManager
{
    use ChangesImportMapping;

    /** Rendered with the page, not in a second request when the tab is opened. */
    protected static bool $isLazy = false;

    protected static string $relationship = 'assessmentPriorityActions';

    protected static ?string $title = 'Priority actions of the assessment';

    private ?MappingPlan $plan = null;

    private function plan(): MappingPlan
    {
        return $this->plan ??= app(MappingPlanner::class)->plan($this->import());
    }

    /** The plan changes after every action, so it is asked for again. */
    public function onMappingChanged(): void
    {
        $this->plan = null;
    }

    /** What confirming does with an action: one of 'updated', 'removed', 'kept', 'kept_in_use'. */
    private function outcome(PriorityAction $action): string
    {
        $plan = $this->plan();
        foreach ($plan->actions as $planned) {
            if ($planned->existing?->id === $action->id) {
                return 'updated';
            }
        }
        $has = fn (array $list): bool => in_array($action->id, array_map(fn (PriorityAction $a): int => $a->id, $list), true);

        return match (true) {
            $has($plan->removals) => 'removed',
            $has($plan->keptUnused) => 'kept',
            $has($plan->keptInUse) => 'kept_in_use',
            default => 'updated',
        };
    }

    /** Ids of the assessment's actions with one of the given outcomes, as a list for SQL (0 when there are none). */
    private function outcomeIds(string ...$outcomes): string
    {
        $ids = $this->import()->assessmentPriorityActions()->pluck('priority_actions.id')
            ->filter(fn ($id): bool => in_array($this->outcome(PriorityAction::findOrFail($id)), $outcomes, true))
            ->map(fn ($id): int => (int) $id);

        return $ids->isEmpty() ? '0' : $ids->implode(',');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->when($this->getTableSortColumn() === null, fn (Builder $q) => $q->orderBy('priority_actions.code')))
            ->paginated(false)
            ->columns([
                TextColumn::make('code')->sortable(),
                TextColumn::make('short_name')->label('Short name')->wrap()->sortable(),
                TextColumn::make('outcome')->label('When the mapping is confirmed')->badge()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        'case when priority_actions.id in ('.$this->outcomeIds('updated', 'kept', 'kept_in_use').') then 0 else 1 end '.($direction === 'desc' ? 'desc' : 'asc'),
                    )->orderBy('priority_actions.code'))
                    ->state(fn (PriorityAction $r): string => match ($this->outcome($r)) {
                        'updated' => 'Updated by a code',
                        'removed' => 'Removed: no code uses it',
                        'kept' => 'Kept by your choice',
                        default => 'Kept: it has extracts, statements or themes',
                    })
                    ->color(fn (PriorityAction $r): string => match ($this->outcome($r)) {
                        'updated' => 'success',
                        'removed' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->recordActions([
                Action::make('keep')
                    ->label('Keep')
                    ->icon('heroicon-o-lock-closed')
                    ->visible(fn (PriorityAction $r): bool => $this->canChangeMapping() && $this->outcome($r) === 'removed')
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->action(function (PriorityAction $record): void {
                        $this->setKept($record, true);
                    }),
                Action::make('unkeep')
                    ->label('Do not keep')
                    ->icon('heroicon-o-trash')
                    ->color('gray')
                    ->visible(fn (PriorityAction $r): bool => $this->canChangeMapping() && $this->outcome($r) === 'kept')
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->action(function (PriorityAction $record): void {
                        $this->setKept($record, false);
                    }),
            ]);
    }

    private function setKept(PriorityAction $action, bool $keep): void
    {
        $import = $this->import();
        $kept = collect($import->kept_priority_action_ids ?? [])->map(fn ($id) => (int) $id);
        $kept = $keep ? $kept->push($action->id) : $kept->reject(fn (int $id) => $id === $action->id);
        $import->update(['kept_priority_action_ids' => $kept->unique()->values()->all()]);
        $this->plan = null;
        $this->mappingChanged();
    }
}
