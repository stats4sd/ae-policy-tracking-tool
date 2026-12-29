<?php

namespace App\Filament\App\Resources\Imports;

use App\Enums\ImportStatus;
use App\Filament\App\Clusters\Setup\SetupCluster;
use App\Filament\App\Resources\Imports\Pages\ListImports;
use App\Filament\App\Resources\Imports\Pages\ViewImport;
use App\Filament\App\Resources\Imports\RelationManagers\CodesRelationManager;
use App\Filament\App\Resources\Imports\RelationManagers\DocumentsRelationManager;
use App\Filament\App\Resources\Imports\RelationManagers\PriorityActionsRelationManager;
use App\Filament\App\Resources\Imports\RelationManagers\ReviewQueueRelationManager;
use App\Models\Assessment;
use App\Models\Import;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The imports of the current assessment (spec 6.3): the list, and from there the screen where a person checks and
 * confirms how the codes and documents of a source project map to the assessment. Every member of the assessment sees
 * the imports and can work through the review queue. Everything else is for assessment admins and platform admins.
 */
class ImportResource extends Resource
{
    /** In the sidebar of "0. Setup", as its last item. */
    protected static ?string $cluster = SetupCluster::class;

    protected static ?int $navigationSort = 10;

    protected static ?string $model = Import::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::ArrowUpTray;

    protected static ?string $navigationLabel = 'Imports';

    /** Whether the signed-in user may upload, map, build, complete and roll back the imports of the current assessment. */
    public static function userCanManage(): bool
    {
        $assessment = Filament::getTenant();

        return $assessment instanceof Assessment && (auth()->user()?->isAssessmentAdmin($assessment) ?? false);
    }

    /** Whether the signed-in user may see the imports of the current assessment and review their quotations: any member (spec 10). */
    public static function userCanReview(): bool
    {
        $assessment = Filament::getTenant();

        return $assessment instanceof Assessment && (auth()->user()?->canAccessTenant($assessment) ?? false);
    }

    public static function canViewAny(): bool
    {
        return self::userCanReview();
    }

    public static function canView(Model $record): bool
    {
        return self::userCanReview();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Only the imports of the current assessment. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('imports.assessment_id', Filament::getTenant()?->getKey());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('Import')->prefix('#'),
                TextColumn::make('status')->badge(),
                TextColumn::make('user.name')->label('Started by'),
                TextColumn::make('codes_count')->counts('codes')->label('Codes'),
                TextColumn::make('documents_count')->counts('documents')->label('Documents'),
                TextColumn::make('created_at')->label('Uploaded')->dateTime(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label(fn (Import $record): string => $record->status === ImportStatus::AwaitingMapping && ! $record->isMappingConfirmed() ? 'Check the mapping' : 'View')
                    ->authorize(fn (): bool => self::userCanReview()),
            ])
            ->emptyStateHeading('No imports yet')
            ->emptyStateDescription('An import brings the coding of a project file into this assessment.');
    }

    public static function getRelations(): array
    {
        return [
            ReviewQueueRelationManager::class,
            CodesRelationManager::class,
            DocumentsRelationManager::class,
            PriorityActionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImports::route('/'),
            'view' => ViewImport::route('/{record}'),
        ];
    }
}
