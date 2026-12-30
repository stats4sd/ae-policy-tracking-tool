<?php

namespace App\Filament\Admin\Resources\DefaultPriorityActions;

use App\Filament\Admin\Resources\DefaultPriorityActions\Pages\ListDefaultPriorityActions;
use App\Filament\Admin\Resources\DefaultPriorityActions\Pages\ViewDefaultPriorityAction;
use App\Filament\Admin\Resources\DefaultPriorityActions\RelationManagers\SearchTermsRelationManager;
use App\Models\DefaultPriorityAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DefaultPriorityActionResource extends Resource
{
    protected static ?string $model = DefaultPriorityAction::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Default priority actions';

    protected static ?string $modelLabel = 'default priority action';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Forms\Components\TextInput::make('code')
                    ->label('Code')
                    ->helperText('Recommendation and number, for example 1.1 or 4.5. The recommendation is taken from the code. Changing the default list does not change assessments that already exist.')
                    ->required()
                    ->regex('/^\d{1,4}\.\d{1,4}$/')
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('short_name'),
                Forms\Components\Textarea::make('name')
                    ->label('Long Name / Description')
                    ->rows(4),
            ]);
    }

    // Add an infolist method to display the long name/description when viewing a record
    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Details')
                    ->schema([
                        TextEntry::make('code')->label('Code')->inlineLabel(),
                        TextEntry::make('short_name')->label('Short Name')->inlineLabel(),
                        TextEntry::make('name')->label('Description')->inlineLabel(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->ordered())
            ->columns([
                TextColumn::make('code'),
                TextColumn::make('name')->wrap(),
                TextColumn::make('short_name')->wrap(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateActions([
                CreateAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            SearchTermsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDefaultPriorityActions::route('/'),
            'view' => ViewDefaultPriorityAction::route('/{record}'),
        ];
    }
}
