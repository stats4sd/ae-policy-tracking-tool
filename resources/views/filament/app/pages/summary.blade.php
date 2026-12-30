<x-filament-panels::page>
    <div class="space-y-6" x-data="{ showOverview: false }">
        @include('filament.app.pages.summary.header')

        @if($summary->quotationCount() === 0)
            <x-filament::section class="dash-section">
                <p class="text-sm text-gray-600">
                    There are no verified quotations yet. The summary fills in as quotations are verified, linked to priority actions and scored.
                </p>
            </x-filament::section>
        @else
            @include('filament.app.pages.summary.figures')
            @include('filament.app.pages.summary.recommendations')
        @endif

        <x-filament::section class="header-dark dash-section" heading="RECOMMENDED ACTIONS"
                             description="Concrete next steps for national policy, written by the assessment team from the openings below">
            <div class="dash-bare-table">
                {{ $this->table }}
            </div>

            @if($this->canEditRecommendedActions())
                <div class="mt-4 flex flex-wrap gap-3">
                    {{ $this->addRecommendedAction }}
                    {{ $this->reorderRecommendedActionsAction }}
                </div>
            @endif
        </x-filament::section>

        @if($summary->quotationCount() > 0)
            @include('filament.app.pages.summary.openings')
            @include('filament.app.pages.summary.priority-actions')
            @include('filament.app.pages.summary.priority-action-detail')
            @include('filament.app.pages.summary.documents')
        @endif
    </div>
</x-filament-panels::page>
