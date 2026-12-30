@use('App\Models\Score')

{{-- Recommendation scores --}}
<x-filament::section class="header-dark dash-section" heading="CFS RECOMMENDATIONS"
                     description="Score of each recommendation: highest alignment score, plus 1 if any quotation is exemplary, minus the most severe regressive score">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        @foreach($summary->recommendations() as $recommendation)
            @php($profile = $summary->profileOf($recommendation))
            <div class="flex flex-col gap-2 border border-gray-200 bg-white p-3" wire:key="recommendation-{{ $recommendation->id }}">
                <div class="flex items-start justify-between gap-2">
                    <div class="text-sm">
                        <span class="font-mono text-xs text-gray-500">Rec {{ $recommendation->code ?: $recommendation->id }}</span>
                        <div class="font-medium text-gray-800" title="{{ $recommendation->name }}">{{ $recommendation->display_title }}</div>
                    </div>
                    <x-dashboard.score-chip :score="$profile->scored() > 0 ? $profile->score() : null" class="h-10 w-12 shrink-0 text-lg! font-semibold"/>
                </div>
                <x-dashboard.score-breakdown :profile="$profile"/>
                <x-dashboard.score-bar :profile="$profile" height="h-3"/>
                <p class="mt-auto text-xs text-gray-500">
                    {{ number_format($profile->scored()) }} scored · {{ number_format($profile->constraints) }} {{ Str::plural('constraint', $profile->constraints) }}
                    <br>
                    {{ $summary->documentCountOf($recommendation) }} {{ Str::plural('document', $summary->documentCountOf($recommendation)) }}
                    <br>
                    {{ $summary->priorityActionsWithEvidence($recommendation)->count() }} of {{ $summary->priorityActions($recommendation)->count() }} priority actions with evidence
                </p>
            </div>
        @endforeach
    </div>
    <div class="mt-4 border-t border-gray-100 pt-3">
        <x-dashboard.score-legend :scores="Score::scaleNames()" :aggregate="true"/>
    </div>
</x-filament::section>
