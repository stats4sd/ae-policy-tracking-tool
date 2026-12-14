<?php

namespace App\Filament\App\Clusters\Setup\Resources\PriorityActions;

use App\Filament\App\Clusters\Setup\Resources\PriorityActions\Pages\ListPriorityActions;
use App\Filament\App\Clusters\Setup\SetupCluster;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * The assessment's own list of priority actions. Every member can see it. Only the assessment's admins can change it.
 */
class PriorityActionResource extends Resource
{
    protected static ?string $cluster = SetupCluster::class;

    protected static ?string $model = PriorityAction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Priority Actions';

    protected static ?string $modelLabel = 'priority action';

    protected static ?string $recordTitleAttribute = 'code';

    /** Whether the signed-in user may change this assessment's priority actions. */
    public static function userCanManage(): bool
    {
        $user = auth()->user();
        $assessment = Filament::getTenant();

        return $user !== null && $assessment !== null && $user->isAssessmentAdmin($assessment);
    }

    public static function canCreate(): bool
    {
        return static::userCanManage();
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCanManage();
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCanManage();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return PriorityAction::query()
            ->forAssessment(Filament::getTenant())
            ->with('recommendation')
            ->withCount([
                'extracts',
                'themes',
                'searchTerms',
                'statements' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->ordered();
    }

    public static function form(Schema $schema): Schema
    {
        $assessmentId = Filament::getTenant()?->getKey();

        return $schema
            ->columns(1)
            ->components([
                TextInput::make('code')
                    ->label('Code')
                    ->helperText('Recommendation and number, for example 4.6. The recommendation is taken from the code.')
                    ->required()
                    ->regex('/^\d{1,4}\.\d{1,4}$/')
                    ->validationMessages(['regex' => 'Use the form 1.2: the recommendation, a dot, then the number.'])
                    ->unique(
                        table: 'priority_actions',
                        column: 'code',
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('assessment_id', $assessmentId),
                    )
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $recommendationId = (int) explode('.', (string) $value)[0];

                        if (! Recommendation::whereKey($recommendationId)->exists()) {
                            $fail("There is no recommendation {$recommendationId}.");
                        }
                    }),
                TextInput::make('short_name')
                    ->label('Short name')
                    ->required()
                    ->maxLength(255),
                Textarea::make('name')
                    ->label('Long name / description')
                    ->required()
                    ->rows(4)
                    ->maxLength(400),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated(false)
            ->groups([
                Group::make('recommendation_id')
                    ->label('Recommendation')
                    ->getTitleFromRecordUsing(fn (PriorityAction $record): string => $record->recommendation->code_and_short_title),
            ])
            ->defaultGroup('recommendation_id')
            ->groupingSettingsHidden()
            ->columns([
                TextColumn::make('code')->label('Code'),
                TextColumn::make('short_name')->label('Short name')->wrap(),
                TextColumn::make('name')->label('Description')->wrap(),
                TextColumn::make('extracts_count')->label('Extracts')->alignEnd(),
                TextColumn::make('statements_count')->label('Statements')->alignEnd(),
                TextColumn::make('themes_count')->label('Themes')->alignEnd(),
                TextColumn::make('search_terms_count')->label('Search terms')->alignEnd(),
            ])
            ->recordActions([
                // Table actions do not look at canEdit() and canDelete() above, so each one is authorized here.
                EditAction::make()
                    ->authorize(fn (): bool => static::userCanManage())
                    ->modalWidth('2xl'),
                DeleteAction::make()
                    ->authorize(fn (): bool => static::userCanManage())
                    ->disabled(fn (PriorityAction $record): bool => static::isInUse($record))
                    ->tooltip(fn (PriorityAction $record): ?string => static::isInUse($record)
                        ? 'In use by extracts, statements or themes. It cannot be deleted.'
                        : null)
                    ->modalDescription(fn (PriorityAction $record): string => $record->search_terms_count > 0
                        ? "Its {$record->search_terms_count} search term(s) will be deleted too."
                        : 'This cannot be undone.')
                    // The button is disabled for a priority action in use. This catches one that became in use since the page loaded.
                    ->before(function (DeleteAction $action, PriorityAction $record): void {
                        if ($record->isInUse()) {
                            Notification::make()
                                ->title("{$record->code} is in use")
                                ->body('Extracts, statements or themes use it, so it cannot be deleted.')
                                ->danger()
                                ->send();

                            $action->cancel();
                        }
                    }),
            ]);
    }

    /** Uses the counts loaded with the list: no extra queries per row. */
    private static function isInUse(PriorityAction $record): bool
    {
        return ($record->extracts_count ?? 0) + ($record->statements_count ?? 0) + ($record->themes_count ?? 0) > 0;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriorityActions::route('/'),
        ];
    }
}
