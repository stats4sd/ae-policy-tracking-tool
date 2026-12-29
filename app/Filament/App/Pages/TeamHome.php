<?php

namespace App\Filament\App\Pages;

use App\Support\Dashboard\TeamProgress;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;

class TeamHome extends Page
{
    protected string $view = 'filament.app.pages.team-home';

    protected static string $routePath = '/home';

    protected static ?string $navigationLabel = 'Home';

    protected static ?string $title = 'Team home';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Home;

    public static function getRoutePath(Panel $panel): string
    {
        return static::$routePath;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $assessment = Filament::getTenant();
        $progress = TeamProgress::for($assessment);

        return [
            'assessment' => $assessment,
            'team' => $progress->team(),
            'counts' => $progress->counts(),
            'steps' => $progress->steps(),
            'outstanding' => $progress->outstanding(),
            'byPriorityAction' => $progress->byPriorityAction(),
            'missingStatements' => $progress->missingStatements(),
            'timeline' => $progress->timeline(),
        ];
    }
}
