<?php

namespace App\Filament\App\Resources\Imports\RelationManagers;

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Enums\ScoreGroup;
use App\Filament\App\Resources\Imports\RelationManagers\Concerns\ChangesImportMapping;
use App\Models\DefaultPriorityAction;
use App\Models\ImportCode;
use App\Models\PriorityAction;
use App\Models\Score;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The codes of the source project and what each becomes. Amber and red rows come first. */
class CodesRelationManager extends RelationManager
{
    use ChangesImportMapping;

    /** Rendered with the page, not in a second request when the tab is opened. */
    protected static bool $isLazy = false;

    protected static string $relationship = 'codes';

    protected static ?string $title = 'Codes';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $query->with(['defaultPriorityAction', 'score', 'mergeInto']);

                // Rows that need a look come first, until the person sorts a column.
                if ($this->getTableSortColumn() === null) {
                    $query->orderByRaw("case when confirmed_at is null and match_status in ('unmapped','suggested','new') then 0 else 1 end")->orderBy('id');
                }

                return $query;
            })
            ->recordActionsPosition(RecordActionsPosition::BeforeColumns)
            ->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('name')->label('Code in the project')->searchable()->sortable()->wrap()
                    ->description(fn (ImportCode $r): ?string => $r->group_names ? implode(', ', $r->group_names) : null),
                TextColumn::make('quotation_count')->label('Quotations')->numeric()->sortable(),
                TextColumn::make('target_type')->label('Becomes')->badge()->sortable(),
                TextColumn::make('match_status')->label('Status')->badge()->sortable()
                    ->tooltip(fn (ImportCode $r): string => $r->match_reason ?: 'Not proposed yet'),
                TextColumn::make('proposed_code')->label('Code')->sortable(),
                TextColumn::make('proposed_short_name')->label('Short name')->sortable()->wrap(),
                TextColumn::make('defaultPriorityAction.code')->label('Default action')->sortable(),
                TextColumn::make('score.name')->label('Score')->sortable(),
                TextColumn::make('mergeInto.name')->label('Merged into')->sortable()->wrap(),
                IconColumn::make('confirmed_at')->label('Confirmed')->boolean()->sortable()
                    ->state(fn (ImportCode $r): bool => $r->confirmed_at !== null),
            ])
            ->filters([
                SelectFilter::make('match_status')->label('Status')->options(ImportMatchStatus::class),
                SelectFilter::make('target_type')->label('Becomes')->options(ImportCodeTarget::class),
            ])
            ->recordActions([
                Action::make('confirmCode')
                    ->label('Confirm')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (ImportCode $r): bool => $this->canChangeMapping()
                        && $r->confirmed_at === null
                        && $r->target_type !== ImportCodeTarget::Unmapped
                        && in_array($r->match_status, [ImportMatchStatus::Suggested, ImportMatchStatus::New], true))
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->tooltip(fn (ImportCode $r): ?string => $r->match_reason)
                    ->action(function (ImportCode $record): void {
                        $this->markDecided($record);
                        $this->mappingChanged();
                    }),

                Action::make('editCode')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (): bool => $this->canChangeMapping())
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->modalHeading(fn (ImportCode $r): string => "Map: {$r->name}")
                    ->modalDescription(fn (ImportCode $r): string => (string) $r->match_reason)
                    ->fillForm(fn (ImportCode $r): array => [
                        'target_type' => $r->target_type === ImportCodeTarget::Unmapped ? null : $r->target_type->value,
                        'default_priority_action_id' => $r->default_priority_action_id,
                        'priority_action_id' => $r->priority_action_id,
                        'proposed_code' => $r->proposed_code,
                        'proposed_short_name' => $r->proposed_short_name,
                        'proposed_name' => $r->proposed_name,
                        'merge_into_import_code_id' => $r->merge_into_import_code_id,
                        'score_id' => $r->score_id,
                    ])
                    ->schema($this->editForm())
                    ->action(function (ImportCode $record, array $data): void {
                        $this->saveCode($record, $data);
                        $this->mappingChanged();
                    }),
            ])
            ->emptyStateHeading('This import has no codes');
    }

    /** @return array<int, mixed> */
    private function editForm(): array
    {
        $isAction = fn (Get $get): bool => $get('target_type') === ImportCodeTarget::PriorityAction->value;

        return [
            Select::make('target_type')
                ->label('This code becomes')
                ->options([
                    ImportCodeTarget::PriorityAction->value => 'A priority action',
                    ImportCodeTarget::Score->value => 'A score',
                    ImportCodeTarget::Constraint->value => 'A constraint',
                    ImportCodeTarget::Ignore->value => 'Nothing: ignore it',
                ])
                ->required()
                ->live(),

            // Priority action
            Select::make('default_priority_action_id')
                ->label('Default action it is linked to')
                ->helperText('Linking keeps the keywords of the default action. Leave empty for an action of this project only.')
                ->options(fn (): array => DefaultPriorityAction::orderBy('recommendation_id')->orderBy('number')->get()
                    ->mapWithKeys(fn (DefaultPriorityAction $d): array => [$d->id => "{$d->code} {$d->short_name}"])->all())
                ->placeholder('Not linked to a default action')
                ->visible($isAction),
            Select::make('priority_action_id')
                ->label('Existing action of this assessment to update')
                ->helperText('Leave empty to use the assessment\'s copy of the default action, or to create a new action.')
                ->options(fn (): array => PriorityAction::forAssessment($this->import()->assessment_id)->orderBy('id')->get()
                    ->mapWithKeys(fn (PriorityAction $a): array => [$a->id => "{$a->code} {$a->short_name}"])->all())
                ->placeholder('None')
                ->visible($isAction),
            TextInput::make('proposed_code')
                ->label('Code')
                ->helperText('Recommendation, a dot, then the number. For example 3.4.')
                ->required($isAction)
                ->regex('/^[1-5]\.\d{1,4}$/')
                ->validationMessages(['regex' => 'Use the form 3.4: recommendation 1 to 5, a dot, then the number.'])
                ->visible($isAction),
            TextInput::make('proposed_short_name')->label('Short name')->required($isAction)->maxLength(200)->visible($isAction),
            Textarea::make('proposed_name')->label('Full text')->rows(3)->maxLength(400)->visible($isAction),
            Select::make('merge_into_import_code_id')
                ->label('Merge into another code')
                ->helperText('The action gets the quotations of both codes. The other code must be a priority action that is not merged itself.')
                ->options(fn (?ImportCode $record): array => $this->import()->codes()
                    ->where('target_type', ImportCodeTarget::PriorityAction->value)
                    ->whereNull('merge_into_import_code_id')
                    ->when($record, fn (Builder $q) => $q->whereKeyNot($record->getKey()))
                    ->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('Do not merge')
                ->visible($isAction),

            // Score and Constraint
            Select::make('score_id')
                ->label('Score')
                ->options(fn (Get $get): array => Score::query()
                    ->when($get('target_type') === ImportCodeTarget::Constraint->value,
                        fn (Builder $q) => $q->where('group', ScoreGroup::Constraint->value))
                    ->orderBy('id')->get()
                    ->mapWithKeys(fn (Score $s): array => [$s->id => $s->name])->all())
                ->required(fn (Get $get): bool => in_array($get('target_type'), [ImportCodeTarget::Score->value, ImportCodeTarget::Constraint->value], true))
                ->visible(fn (Get $get): bool => in_array($get('target_type'), [ImportCodeTarget::Score->value, ImportCodeTarget::Constraint->value], true)),
        ];
    }

    /** Saving an edit does not confirm: the person still has to press Confirm on the row. */
    private function saveCode(ImportCode $code, array $data): void
    {
        $target = ImportCodeTarget::from($data['target_type']);
        $isAction = $target === ImportCodeTarget::PriorityAction;
        $hasScore = in_array($target, [ImportCodeTarget::Score, ImportCodeTarget::Constraint], true);

        $code->forceFill([
            'target_type' => $target,
            'default_priority_action_id' => $isAction ? ($data['default_priority_action_id'] ?? null) : null,
            'priority_action_id' => $isAction ? ($data['priority_action_id'] ?? null) : null,
            'proposed_code' => $isAction ? trim((string) ($data['proposed_code'] ?? '')) : null,
            'proposed_short_name' => $isAction ? trim((string) ($data['proposed_short_name'] ?? '')) : null,
            'proposed_name' => $isAction ? trim((string) ($data['proposed_name'] ?? '')) : null,
            'merge_into_import_code_id' => $isAction ? ($data['merge_into_import_code_id'] ?? null) : null,
            'score_id' => $hasScore ? ($data['score_id'] ?? null) : null,
        ]);
        $code->forceFill([
            'match_status' => ImportMatchStatus::Suggested,
            'match_reason' => 'Changed by hand. Check it, then press Confirm.',
            'confirmed_at' => null,
            'confirmed_by_id' => null,
        ])->save();

        // Codes merged into this one have nowhere to go when it stops being an action.
        if (! $isAction) {
            $this->import()->codes()->where('merge_into_import_code_id', $code->id)->update(['merge_into_import_code_id' => null]);
        }
    }

    private function markDecided(ImportCode $code): void
    {
        $code->forceFill([
            'match_status' => ImportMatchStatus::Matched,
            'confirmed_at' => now(),
            'confirmed_by_id' => auth()->id(),
        ])->save();
    }
}
