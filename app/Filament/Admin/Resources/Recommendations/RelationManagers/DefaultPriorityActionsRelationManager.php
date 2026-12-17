<?php

namespace App\Filament\Admin\Resources\Recommendations\RelationManagers;

use App\Filament\Admin\Resources\DefaultPriorityActions\DefaultPriorityActionResource;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class DefaultPriorityActionsRelationManager extends RelationManager
{
    protected static string $relationship = 'defaultPriorityActions';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Forms\Components\TextInput::make('code')
                    ->label('Code')
                    ->helperText('E.g. 1.1, 1.2, 2.1, etc. The recommendation is taken from the code.')
                    ->required()
                    ->regex('/^\d{1,4}\.\d{1,4}$/')
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('short_name'),
                Forms\Components\Textarea::make('name')
                    ->label('Long Name / Description')
                    ->rows(4),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('code')
            ->modifyQueryUsing(fn ($query) => $query->ordered())
            ->columns([
                Tables\Columns\TextColumn::make('code'),
                Tables\Columns\TextColumn::make('short_name')
                    ->wrap(),
                Tables\Columns\TextColumn::make('default_search_terms_count')
                    ->label('# Search Terms')
                    ->counts('defaultSearchTerms'),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                Action::make('View')
                    ->label('View + Update Search Terms')
                    ->url(fn ($record) => DefaultPriorityActionResource::getUrl('view', ['record' => $record->id])),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->groupedBulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->recordUrl(fn ($record) => DefaultPriorityActionResource::getUrl('view', ['record' => $record->id]));
    }
}
