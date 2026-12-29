<?php

namespace App\Filament\App\Resources\Imports\Pages;

use App\Filament\App\Resources\Imports\ImportResource;
use App\Imports\Exceptions\MappingNotConfirmable;
use App\Imports\Mapping\ImportAutoMapper;
use App\Imports\Mapping\MappingConfirmer;
use App\Imports\Mapping\MappingPlan;
use App\Imports\Mapping\MappingPlanner;
use App\Models\Import;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\On;
use LogicException;

/**
 * The mapping screen (spec 6.3): a summary and the problems at the top, the codes, documents and priority actions
 * below as tables, and the two actions "Propose again" and "Confirm mapping".
 *
 * @property Import $record
 */
class ViewImport extends ViewRecord
{
    protected static string $resource = ImportResource::class;

    /** The tables are wide: use the whole screen. */
    protected Width|string|null $maxContentWidth = Width::Full;

    public function getTitle(): string
    {
        return "Import #{$this->record->id}";
    }

    /** Tables below tell this page that something changed, so the summary and problems are shown again. */
    #[On('import-mapping-changed')]
    public function refreshMapping(): void
    {
        $this->record = Import::findOrFail($this->record->id);
    }

    private function plan(): MappingPlan
    {
        return app(MappingPlanner::class)->plan(Import::findOrFail($this->record->id));
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Summary')->columns(1)->schema([
                TextEntry::make('status')->badge(),
                TextEntry::make('summary')
                    ->label('Codes')
                    ->state(function (): string {
                        $import = Import::findOrFail($this->record->id);
                        $s = app(ImportAutoMapper::class)->summary($import);
                        $toCheck = $import->codes()->whereIn('match_status', ['suggested', 'new', 'unmapped'])->whereNull('confirmed_at')->count();

                        return "{$s['total']} codes: {$s['matched']} matched, {$s['suggested']} to check, {$s['new']} new actions, {$s['unmapped']} not decided. {$toCheck} still need a decision or a confirmation.";
                    }),
                TextEntry::make('confirmed')
                    ->label('Mapping')
                    ->state(fn (): string => $this->record->isMappingConfirmed()
                        ? 'Confirmed on '.$this->record->mapping_confirmed_at->format('j M Y H:i').'.'
                        : 'Not confirmed yet. Check the amber and red rows, then confirm.'),
            ]),
            Section::make('Problems')
                ->description('These stop the confirmation. Fix every one of them.')
                ->visible(fn (): bool => $this->record->isMappingEditable() && ! $this->plan()->canConfirm())
                ->schema([
                    TextEntry::make('problems')->hiddenLabel()->bulleted()->color('danger')
                        ->state(fn (): array => $this->plan()->problemMessages()),
                ]),
            Section::make('Notices')
                ->description('These do not stop the confirmation. Read them first.')
                ->visible(fn (): bool => $this->record->isMappingEditable() && $this->plan()->notices !== [])
                ->collapsed()
                ->schema([
                    TextEntry::make('notices')->hiddenLabel()->bulleted()
                        ->state(fn (): array => array_map(fn (array $n): string => $n['message'], $this->plan()->notices)),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('proposeAgain')
                ->label('Propose again')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn (): bool => $this->record->isMappingEditable())
                ->authorize(fn (): bool => ImportResource::userCanManage())
                ->requiresConfirmation()
                ->modalHeading('Propose the mapping again?')
                ->modalDescription('Every choice you made on this screen is replaced by a new proposal.')
                ->action(function (): void {
                    try {
                        app(ImportAutoMapper::class)->run(Import::findOrFail($this->record->id));
                    } catch (LogicException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }
                    $this->afterChange();
                    Notification::make()->title('A new mapping was proposed')->success()->send();
                }),

            Action::make('confirmMapping')
                ->label('Confirm mapping')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->isMappingEditable())
                ->authorize(fn (): bool => ImportResource::userCanManage())
                ->requiresConfirmation()
                ->modalHeading('Confirm the mapping?')
                ->modalDescription('The assessment\'s priority actions are changed as shown. A snapshot is taken first, so the change can be undone.')
                ->action(function (): void {
                    try {
                        $result = app(MappingConfirmer::class)->confirm(Import::findOrFail($this->record->id), auth()->user());
                    } catch (MappingNotConfirmable $e) {
                        $this->afterChange();
                        Notification::make()->title('The mapping cannot be confirmed yet')
                            ->body(implode("\n", $e->plan->problemMessages()))->danger()->persistent()->send();

                        return;
                    } catch (AuthorizationException|LogicException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->afterChange();
                    Notification::make()->title('Mapping confirmed')
                        ->body("{$result->updated} priority actions updated, {$result->created} created, {$result->removed} removed, {$result->keptInUse} kept because they are in use.")
                        ->success()->send();
                }),
        ];
    }

    /** Shows the new state here and in the tables below. */
    private function afterChange(): void
    {
        $this->record = Import::findOrFail($this->record->id);
        $this->dispatch('import-mapping-changed');
    }
}
