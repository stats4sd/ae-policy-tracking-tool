<?php

namespace App\Filament\App\Pages;

use App\Enums\AssessmentStatus;
use App\Models\Assessment;
use App\Models\Recommendation;
use App\Services\HelperService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;

class AssessmentOverview extends Page
{
    protected string $view = 'filament.app.pages.assessment-overview';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::DocumentText;

    protected static ?string $navigationLabel = '3. Review Statements';

    public ?Assessment $assessment;

    public ?Collection $statementsByType;

    public ?Collection $recommendations;

    public int $activeTab;

    public Recommendation $activeRecommendation;

    /** The assessment's own priority actions under the active recommendation. */
    public Collection $activePriorityActions;

    public function __construct()
    {
        $this->assessment = HelperService::getCurrentTenant();
        $this->recommendations = Recommendation::all();

        $this->activeTab = $this->recommendations->first()?->id ?? 1;
        $this->updateActiveRecommendation();
    }

    /** The tenant may not be known yet when the constructor runs, so load everything that needs it again here. */
    public function mount(): void
    {
        $this->assessment = HelperService::getCurrentTenant();
        $this->updateActiveRecommendation();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ready-for-review')
                ->label('Mark as Ready For Review')
                ->color('info')
                ->outlined()
                ->visible(Filament::getTenant()->status === AssessmentStatus::InProgress)
                ->action(function () {

                    $record = Filament::getTenant();

                    if ($record->status === AssessmentStatus::InProgress) {
                        $record->status = AssessmentStatus::Review;
                        $record->finalised_at = Carbon::now();
                        $record->save();

                        $this->js('window.location.reload()');

                    }
                }),
            Action::make('not-ready')
                ->label('Mark as Not Ready')
                ->color('info')
                ->visible(Filament::getTenant()->status === AssessmentStatus::Review)
                ->action(function () {

                    $record = Filament::getTenant();

                    if ($record->status === AssessmentStatus::Review) {
                        $record->status = AssessmentStatus::InProgress;
                        $record->finalised_at = null;
                        $record->save();

                        $this->js('window.location.reload()');
                    }
                }),
        ];
    }

    public function getHeading(): string
    {

        return 'Assessment for '.($this->assessment->jurisdiction?->name ?? $this->assessment->title ?? '');
    }

    public function getSubheading(): ?string
    {
        return (new Carbon($this->assessment->created_at))->format('Y-m-d').'    | '.$this->assessment->status->value;
    }

    #[On('tabChanged')]
    public function setActiveTab(int $index)
    {
        $this->activeTab = $index;
        $this->updateActiveRecommendation();
    }

    public function updateActiveRecommendation()
    {
        $this->activeRecommendation = $this->recommendations->firstWhere('id', $this->activeTab);
        $this->activePriorityActions = $this->assessment
            ? $this->assessment->priorityActions()
                ->where('recommendation_id', $this->activeTab)
                ->with('statements')
                ->ordered()
                ->get()
            : new Collection;
    }
}
