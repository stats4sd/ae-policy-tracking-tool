<?php

namespace App\Livewire;

use App\Models\PriorityAction;
use App\Models\Statement;
use DaveMills\FilamentTableInASchema\TableInSchema;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\Layout\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;
use Livewire\Component;

class StatementEditor extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    public Collection $statements;

    public PriorityAction $priorityAction;

    public function render()
    {
        return view('livewire.statement-editor');
    }

    public function table(Table $table): Table
    {
        return $table
            ->relationship(fn () => $this->priorityAction->statements())
            ->paginated(false)
            ->defaultGroup(Group::make('theme_id')
                ->label('Theme')
                ->getTitleFromRecordUsing(fn ($record) => $record->theme->name ?? 'No Theme')
            )
            ->columns([
                Grid::make([
                    'default' => 2,
                ])
                    ->schema([
                        TextColumn::make('name')
                            ->label('Statement')
                            ->description(fn (Statement $record): string => 'Linked to '.$record->linked_policy_documents->count().' Policy Document(s)')
                            ->wrap(),
                    ]),
            ])
            ->recordActions([
                EditAction::make()
                    ->schema(fn (Statement $record) => [
                        Section::make('Extracts')
                            ->extraAttributes([
                                'class' => 'compact-section',
                            ])
                            ->heading('Document Extracts Linked to This Statement')
                            ->description('The extracts from policy documents that are linked to this statement are shown below. You can refer to these when editing the statement to ensure it accurately reflects the content of the linked documents.')
                            ->schema([
                                TableInSchema::make()
                                    ->table(fn (Table $table): Table => $table
                                        ->paginated(false)
                                        ->relationship(fn () => $record->extracts())
                                        ->defaultGroup(Group::make('policy_document_id')
                                            ->label('Policy Document')
                                            ->getTitleFromRecordUsing(fn ($record) => $record->policyDocument->name ?? 'No Document')
                                            ->collapsible()
                                        )
                                        ->columns([
                                            Grid::make(1)
                                                ->schema([
                                                    TextColumn::make('extract')->label('Extract')->wrap(),

                                                ]),
                                        ])

                                    ),
                            ])->columns(1),
                        Textarea::make('name')
                            ->label('Enter the statement'),
                        Select::make('theme_id')
                            ->label('Theme')
                            ->relationship('theme', 'name', fn (Builder $query) => $query->where('assessment_id', Filament::getTenant()->id)->where('priority_action_id', $this->priorityAction->id))
                            ->nullable(),
                    ])
                    ->after(fn () => $this->dispatch('refreshStatementEditor')),
                DeleteAction::make(),
            ]);
    }

    #[On('refreshStatementEditor')]
    public function refreshData()
    {
        $this->resetTable();
    }
}
