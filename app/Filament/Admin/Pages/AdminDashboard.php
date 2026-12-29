<?php

namespace App\Filament\Admin\Pages;

use App\Enums\AssessmentStatus;
use App\Support\Dashboard\Portfolio;
use App\Support\Dashboard\ScoreScale;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

class AdminDashboard extends Page
{
    protected static string $routePath = '/';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Cog6Tooth;

    protected static ?string $title = 'Tool Administration';

    protected string $view = 'filament.admin.pages.admin-dashboard';

    /** 'all', or the value of an AssessmentStatus. Anything else shows all assessments. */
    #[Url]
    public string $status = 'all';

    public static function getRoutePath(Panel $panel): string
    {
        return static::$routePath;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $portfolio = Portfolio::make();
        $selectedStatus = AssessmentStatus::tryFrom($this->status);

        return [
            'rows' => $portfolio->rows($selectedStatus),
            'selectedStatus' => $selectedStatus,
            'statuses' => AssessmentStatus::cases(),
            'stats' => $portfolio->stats(),
            'signals' => $portfolio->signals(),
            'byRecommendation' => $portfolio->byRecommendation(),
            'recommendationHeadings' => $portfolio->recommendationHeadings(),
            'stalledAfterDays' => Portfolio::STALLED_AFTER_DAYS,
            'portfolio' => $portfolio,
            'scoreNames' => ScoreScale::names(),
        ];
    }
}
