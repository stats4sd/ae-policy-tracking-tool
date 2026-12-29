<?php

namespace App\Filament\App\Resources\Imports\Pages;

use App\Enums\ImportStatus;
use App\Filament\App\Resources\Imports\ImportResource;
use App\Imports\Build\ImportBuilder;
use App\Imports\Build\ImportReviewer;
use App\Imports\Build\ImportRollback;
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
use Filament\Schemas\Components\View;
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

    /** Says which assessment the import belongs to. */
    public function getSubheading(): ?string
    {
        return 'Assessment: '.$this->record->assessment->getFilamentName();
    }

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
            // While the build runs, the page asks for itself again every 5 seconds, so the summary and the buttons stay current.
            Section::make('Summary')->columns(1)->poll(fn (): ?string => $this->record->status === ImportStatus::Building ? '10s' : null)->schema([
                TextEntry::make('status')->badge(),
                TextEntry::make('reading')
                    ->label('Progress')
                    ->visible(fn (): bool => $this->isReading())
                    ->state('The file is being read in the background. This can take a few minutes for a large project. This page checks every few seconds and reloads itself when the file has been read. It needs a queue worker to be running.'),
                TextEntry::make('failure')
                    ->label('Error')
                    ->color('danger')
                    ->visible(fn (): bool => $this->record->status === ImportStatus::Failed && $this->record->error !== null)
                    ->state(fn (): ?string => $this->record->error),
                TextEntry::make('building')
                    ->label('Progress')
                    ->visible(fn (): bool => $this->record->status === ImportStatus::Building)
                    ->state('The documents are being built in the background. The numbers below update by themselves, and this page reloads when the build is finished. It needs a queue worker to be running.'),
                TextEntry::make('next')
                    ->label('Next step')
                    ->visible(fn (): bool => $this->record->status === ImportStatus::AwaitingReview)
                    ->state(fn (): string => 'The build is finished. Go through the Review queue: pair the quotations that have no extract yet, and check the highlights. '
                        .(ImportResource::userCanManage() ? 'Then press "Complete import".' : 'An admin of the assessment then completes the import.')),
                View::make('filament.imports.watch-progress')->visible(fn (): bool => $this->isWorking()),
                TextEntry::make('summary')
                    ->label('Codes')
                    ->visible(fn (): bool => ! $this->isReading() && $this->record->status !== ImportStatus::Failed)
                    ->state(function (): string {
                        $import = Import::findOrFail($this->record->id);
                        $s = app(ImportAutoMapper::class)->summary($import);
                        $toCheck = $import->codes()->whereIn('match_status', ['suggested', 'new', 'unmapped'])->whereNull('confirmed_at')->count();

                        return "{$s['total']} codes: {$s['matched']} matched, {$s['suggested']} to check, {$s['new']} new actions, {$s['unmapped']} not decided. {$toCheck} still need a decision or a confirmation.";
                    }),
                TextEntry::make('confirmed')
                    ->label('Mapping')
                    ->visible(fn (): bool => ! $this->isReading() && $this->record->status !== ImportStatus::Failed)
                    ->state(fn (): string => $this->record->isMappingConfirmed()
                        ? 'Confirmed on '.$this->record->mapping_confirmed_at->format('j M Y H:i').'.'
                        : (ImportResource::userCanManage() ? 'Not confirmed yet. Check the amber and red rows, then confirm.' : 'Not confirmed yet. An admin of the assessment checks and confirms it.')),
                TextEntry::make('build')
                    ->label('Build')
                    ->visible(fn (): bool => in_array($this->record->status, [ImportStatus::Building, ImportStatus::AwaitingReview, ImportStatus::Completed, ImportStatus::Failed], true))
                    ->state(fn (): string => $this->buildSummary()),
            ]),
            Section::make('Not imported')
                ->description('Coded quotations of the project file that could not be read. They are not in this import and get no extract. Add them by hand if they matter.')
                ->visible(fn (): bool => $this->unreadableQuotationCount() > 0)
                ->collapsible()
                ->schema([
                    TextEntry::make('unreadable_count')
                        ->hiddenLabel()
                        ->color('danger')
                        ->state(function (): string {
                            $count = $this->unreadableQuotationCount();
                            $listed = count($this->record->report['quotations']['unsupported'] ?? []);

                            return "{$count} coded quotations could not be read.".($listed < $count ? " The first {$listed} are listed." : '');
                        }),
                    TextEntry::make('unreadable')->hiddenLabel()->bulleted()
                        ->state(fn (): array => $this->unreadableQuotations()),
                ]),
            Section::make('Problems')
                ->description('These stop the confirmation. Fix every one of them.')
                ->visible(fn (): bool => ImportResource::userCanManage() && $this->record->isMappingEditable() && ! $this->plan()->canConfirm())
                ->schema([
                    TextEntry::make('problems')->hiddenLabel()->bulleted()->color('danger')
                        ->state(fn (): array => $this->plan()->problemMessages()),
                ]),
            Section::make('Notices')
                ->description('These do not stop the confirmation. Read them first.')
                ->visible(fn (): bool => ImportResource::userCanManage() && $this->record->isMappingEditable() && $this->plan()->notices !== [])
                ->collapsed()
                ->schema([
                    TextEntry::make('notices')->hiddenLabel()->bulleted()
                        ->state(fn (): array => array_map(fn (array $n): string => $n['message'], $this->plan()->notices)),
                ]),
        ]);
    }

    /** The status the page was opened with. When it changes under the page, the page reloads. */
    public string $watchedStatus = '';

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->watchedStatus = $this->record->status->value;
    }

    /** Whether the queue is working on the import: reading the file, or building. */
    private function isWorking(): bool
    {
        return in_array($this->record->status, [ImportStatus::Uploaded, ImportStatus::Parsing, ImportStatus::Building], true);
    }

    /** Whether the file is still being read (uploaded and waiting for the queue, or parsing). */
    private function isReading(): bool
    {
        return in_array($this->record->status, [ImportStatus::Uploaded, ImportStatus::Parsing], true);
    }

    /** Called by the page every few seconds while the queue works. Reloads the page, with a message, when the import has moved on, so the buttons and tables are the right ones. */
    public function checkProgress(): void
    {
        $this->record = Import::findOrFail($this->record->id);
        if ($this->record->status->value === $this->watchedStatus) {
            // Nothing to show: do not draw the page again, which would replace the buttons under the mouse.
            $this->skipRender();

            return;
        }

        $failed = $this->record->status === ImportStatus::Failed;
        $title = match ($this->record->status) {
            ImportStatus::AwaitingMapping => 'The file has been read. Check the mapping next.',
            ImportStatus::AwaitingReview => 'The build is finished. Review the quotations next.',
            ImportStatus::Failed => 'The import failed.',
            default => null,
        };
        if ($title !== null) {
            $notification = Notification::make()->title($title)->persistent();
            $failed ? $notification->body((string) $this->record->error)->danger()->send() : $notification->success()->send();
        }
        $this->redirect(ImportResource::getUrl('view', ['record' => $this->record]), navigate: false);
    }

    private function buildSummary(): string
    {
        $import = Import::findOrFail($this->record->id);
        $documents = $import->documents()->get(['build_status']);
        $done = $documents->whereIn('build_status', ['built', 'failed'])->count();
        $failed = $documents->where('build_status', 'failed')->count();
        $byStatus = $import->quotations()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $line = "{$done} of {$documents->count()} documents built".($failed > 0 ? ", {$failed} failed" : '').'.';
        if ($byStatus->sum() > 0) {
            $line .= sprintf(' Quotations: %d built, %d need review, %d skipped, %d waiting.', $byStatus['built'] ?? 0, $byStatus['needs_review'] ?? 0, $byStatus['skipped'] ?? 0, $byStatus['pending'] ?? 0);
        }

        return $line;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('startBuild')
                ->label('Start build')
                ->icon('heroicon-o-play')
                ->color('primary')
                ->visible(fn (): bool => $this->record->status === ImportStatus::AwaitingMapping && $this->record->isMappingConfirmed())
                ->authorize(fn (): bool => ImportResource::userCanManage())
                ->requiresConfirmation()
                ->modalHeading('Start the build?')
                ->modalDescription('The documents are created, read and turned into extracts. This takes a while and needs a queue worker. You can roll the import back afterwards.')
                ->action(function (): void {
                    try {
                        $count = app(ImportBuilder::class)->start(Import::findOrFail($this->record->id), auth()->user());
                    } catch (AuthorizationException|LogicException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }
                    $this->afterChange();
                    Notification::make()->title("The build started for {$count} documents")->body('This page follows the progress by itself and reloads when the build is finished.')->success()->send();
                }),

            Action::make('retryFailed')
                ->label('Retry failed documents')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->visible(fn (): bool => $this->record->status === ImportStatus::AwaitingReview && $this->record->documents()->where('build_status', 'failed')->exists())
                ->authorize(fn (): bool => ImportResource::userCanManage())
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        $count = app(ImportBuilder::class)->retryFailed(Import::findOrFail($this->record->id), auth()->user());
                    } catch (AuthorizationException|LogicException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }
                    $this->afterChange();
                    Notification::make()->title("{$count} documents are being built again")->success()->send();
                }),

            Action::make('complete')
                ->label('Complete import')
                ->icon('heroicon-o-flag')
                ->color('success')
                ->visible(fn (): bool => $this->record->status === ImportStatus::AwaitingReview)
                ->authorize(fn (): bool => ImportResource::userCanManage())
                ->requiresConfirmation()
                ->modalHeading('Complete this import?')
                ->modalDescription(function (): string {
                    $import = Import::findOrFail($this->record->id);
                    $blocking = app(ImportReviewer::class)->blockingCount($import);
                    $open = $import->quotations()->where('status', 'needs_review')->whereNotNull('extract_id')->count();

                    return ($blocking > 0 ? "{$blocking} quotations still need a decision and stop the completion. " : '')
                        .($open > 0 ? "{$open} extracts have an open highlight flag; they can stay open. " : '')
                        .'Completing closes the import. It can still be rolled back.';
                })
                ->action(function (): void {
                    try {
                        app(ImportReviewer::class)->complete(Import::findOrFail($this->record->id), auth()->user());
                    } catch (AuthorizationException|LogicException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }
                    $this->afterChange();
                    Notification::make()->title('The import is completed')->success()->send();
                }),

            Action::make('rollBack')
                ->label(fn (): string => $this->changedTheAssessment() ? 'Roll back' : 'Cancel import')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                // Also before the mapping is confirmed: an unfinished import stops the next upload, so a wrong file must be cancellable.
                ->visible(fn (): bool => $this->record->status->isActive() || ($this->record->status !== ImportStatus::RolledBack && $this->changedTheAssessment()))
                ->authorize(fn (): bool => ImportResource::userCanManage())
                ->requiresConfirmation()
                ->modalHeading(fn (): string => $this->changedTheAssessment() ? 'Roll this import back?' : 'Cancel this import?')
                ->modalDescription(fn (): string => $this->changedTheAssessment()
                    ? 'The extracts and documents that this import created are deleted, the assessment\'s priority actions and keywords are put back as they were before the mapping was confirmed, and the import\'s staging data is cleared. Documents that people added their own extracts to are kept. This cannot be undone.'
                    : 'Nothing in the assessment has been changed by this import yet. Its codes, documents and mapping choices are cleared, and another file can be uploaded. This cannot be undone.')
                ->action(function (): void {
                    try {
                        $result = app(ImportRollback::class)->rollback(Import::findOrFail($this->record->id), auth()->user());
                    } catch (AuthorizationException|LogicException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }
                    $this->afterChange();
                    $this->watchedStatus = $this->record->status->value;
                    $kept = array_merge($result->documentsKept, $result->actionsKept);
                    Notification::make()->title('The import was rolled back')
                        ->body("{$result->extractsDeleted} extracts and {$result->documentsDeleted} documents deleted, {$result->actionsRestored} priority actions put back.".($kept !== [] ? ' Kept because they are in use: '.implode('; ', $kept).'.' : ''))
                        ->success()->persistent()->send();
                }),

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

    /** How many coded quotations of the source had no text that could be read (a Word file, no text position). */
    private function unreadableQuotationCount(): int
    {
        return (int) ($this->record->report['quotations']['unsupported_count'] ?? 0);
    }

    /**
     * One line for each document: how many of its quotations could not be read, and why.
     *
     * @return list<string>
     */
    private function unreadableQuotations(): array
    {
        return collect($this->record->report['quotations']['unsupported'] ?? [])
            ->groupBy(fn (array $q): string => ($q['document_name'] ?? $q['document'])."\0".$q['reason'])
            ->map(function ($group): string {
                $first = $group->first();
                $noun = $group->count() === 1 ? 'quotation' : 'quotations';

                return ($first['document_name'] ?? $first['document']).": {$group->count()} {$noun}, {$first['reason']}";
            })
            ->values()
            ->all();
    }

    /** Whether the import has changed the assessment: its mapping was confirmed, or its build was started. */
    private function changedTheAssessment(): bool
    {
        return $this->record->isMappingConfirmed() || $this->record->build_started_at !== null;
    }

    /** Shows the new state here and in the tables below. */
    private function afterChange(): void
    {
        $this->record = Import::findOrFail($this->record->id);
        $this->dispatch('import-mapping-changed');
    }
}
