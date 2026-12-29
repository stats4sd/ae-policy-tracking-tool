<?php

namespace App\Filament\App\Resources\Imports\RelationManagers;

use App\Enums\ImportStatus;
use App\Filament\App\Resources\Imports\RelationManagers\Concerns\ChangesImportMapping;
use App\Models\DocumentType;
use App\Models\ImportDocument;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** The documents of the source project: which ones are imported and what type each is. */
class DocumentsRelationManager extends RelationManager
{
    use ChangesImportMapping;

    /** Rendered with the page, not in a second request when the tab is opened. */
    protected static bool $isLazy = false;

    protected static string $relationship = 'documents';

    protected static ?string $title = 'Documents';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['documentType', 'duplicateOf'])->withCount('quotations')->when($this->getTableSortColumn() === null, fn (Builder $q) => $q->orderBy('id')))
            ->defaultPaginationPageOption(50)
            ->poll(fn (): ?string => $this->import()->status === ImportStatus::Building ? '10s' : null)
            ->columns([
                TextColumn::make('name')->label('Document')->searchable()->sortable()->wrap()
                    ->description(fn (ImportDocument $r): ?string => $r->group_names ? implode(', ', $r->group_names) : null),
                IconColumn::make('include')->label('Imported')->boolean()->sortable(),
                TextColumn::make('documentType.name')->label('Type')->sortable()->placeholder('Not set'),
                TextColumn::make('page_count')->label('Pages')->numeric()->sortable(),
                TextColumn::make('quotations_count')->label('Coded quotations')->numeric()->sortable(),
                TextColumn::make('duplicateOf.name')->label('Duplicate of')->sortable()->wrap()->placeholder('')
                    ->badge()->color('warning'),
                TextColumn::make('build_status')->label('Build')->badge()->placeholder('')
                    ->color(fn (?string $state): string => match ($state) {
                        'built' => 'success', 'failed' => 'danger', default => 'gray'
                    })
                    ->tooltip(fn (ImportDocument $r): ?string => $r->build_error),
                TextColumn::make('unsupported_reason')->label('Problem')->sortable()->wrap()->color('danger')->placeholder(''),
            ])
            ->recordActions([
                Action::make('editDocument')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (): bool => $this->canChangeMapping())
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->modalHeading(fn (ImportDocument $r): string => $r->name)
                    ->fillForm(fn (ImportDocument $r): array => ['include' => $r->include, 'document_type_id' => $r->document_type_id])
                    ->schema([
                        Toggle::make('include')->label('Import this document')
                            ->helperText('A document that is not imported keeps no extracts. Its quotations are left out.'),
                        $this->typeSelect(),
                    ])
                    ->action(function (ImportDocument $record, array $data): void {
                        $record->update(['include' => (bool) $data['include'], 'document_type_id' => $data['document_type_id'] ?? null]);
                        $this->mappingChanged();
                    }),
            ])
            ->headerActions([
                // Bulk actions only reach the rows that are selected, and a table shows one page at a time. These reach every document.
                Action::make('leaveAllOut')
                    ->label('Do not import any document')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->visible(fn (): bool => $this->canChangeMapping())
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->requiresConfirmation()
                    ->modalDescription('Every document of the import, on every page, is left out. Tick the ones you want afterwards.')
                    ->action(function (): void {
                        $this->import()->documents()->update(['include' => false]);
                        $this->mappingChanged();
                    }),
                Action::make('importAll')
                    ->label('Import all documents')
                    ->icon('heroicon-o-check')
                    ->color('gray')
                    ->visible(fn (): bool => $this->canChangeMapping())
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->requiresConfirmation()
                    ->modalDescription('Every document that can be imported is included. Duplicates and documents without a readable PDF stay out.')
                    ->action(function (): void {
                        $this->import()->documents()->whereNull('unsupported_reason')->whereNull('duplicate_of_id')->update(['include' => true]);
                        $this->mappingChanged();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('setType')
                    ->label('Set document type')
                    ->icon('heroicon-o-tag')
                    ->visible(fn (): bool => $this->canChangeMapping())
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->schema([$this->typeSelect()])
                    ->action(function (Collection $records, array $data): void {
                        ImportDocument::whereKey($records->modelKeys())->where('import_id', $this->import()->id)
                            ->update(['document_type_id' => $data['document_type_id'] ?? null]);
                        $this->mappingChanged();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('include')
                    ->label('Import')
                    ->icon('heroicon-o-check')
                    ->visible(fn (): bool => $this->canChangeMapping())
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->action(fn (Collection $records) => $this->setInclude($records, true))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('exclude')
                    ->label('Do not import')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->visible(fn (): bool => $this->canChangeMapping())
                    ->authorize(fn (): bool => $this->canChangeMapping())
                    ->action(fn (Collection $records) => $this->setInclude($records, false))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('This import has no documents');
    }

    private function typeSelect(): Select
    {
        return Select::make('document_type_id')
            ->label('Document type')
            ->options(fn (): array => DocumentType::orderBy('name')->pluck('name', 'id')->all())
            ->placeholder('Not set');
    }

    /** @param Collection<int, ImportDocument> $records */
    private function setInclude(Collection $records, bool $include): void
    {
        ImportDocument::whereKey($records->modelKeys())->where('import_id', $this->import()->id)->update(['include' => $include]);
        $this->mappingChanged();
    }
}
