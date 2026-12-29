<?php

namespace App\Providers;

use App\Filament\App\Pages\RegisterAssessment;
use App\Filament\App\Resources\PolicyDocuments\Pages\ReviewPolicyDocument;
use App\Imports\Atlasti\AtlastiProjectParser;
use App\Imports\ProjectParserRegistry;
use Eloquent;
use Filament\Auth\Pages\Login;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Import source adapters are registered here (one per file format).
        $this->app->singleton(ProjectParserRegistry::class, fn () => (new ProjectParserRegistry)->register(new AtlastiProjectParser));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // unguarded all models across the app
        Eloquent::unguard();

        // footer on some pages
        FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, fn () => view('filament.app.render-hook-components.register-assessment-footer'),
            scopes: [
                RegisterAssessment::class,
                Login::class,
            ]);

        FilamentView::registerRenderHook(PanelsRenderHook::BODY_START, fn () => view('filament.app.render-hook-components.register-assessment-header'),
            scopes: [
                RegisterAssessment::class,
                Login::class,
            ]);

        FilamentView::registerRenderHook(
            PanelsRenderHook::SCRIPTS_AFTER,
            fn (): string => Blade::render('@vite("resources/js/assessment-app.ts")'),
            scopes: [ReviewPolicyDocument::class],
        );

    }
}
