{{-- Title, jurisdiction (unless the title already names it) and size of the assessment, with its description behind "Show overview". Needs x-data="{ showOverview }" on a parent. --}}
@php($years = $summary->documents()->pluck('year')->filter())

{{-- Header --}}
<div class="flex flex-wrap items-baseline justify-between gap-2">
    <div>
        <div class="flex flex-wrap items-baseline gap-3">
            <h2 class="text-xl font-semibold text-gray-900">{{ $assessment->getFilamentName() }}</h2>
            @if(filled($assessment->description))
                <button type="button" class="text-sm text-primary-600 hover:underline" aria-controls="assessment-overview"
                        x-on:click="showOverview = ! showOverview" x-bind:aria-expanded="showOverview"
                        x-text="showOverview ? 'Hide overview' : 'Show overview'">Show overview</button>
            @endif
        </div>
        <p class="text-sm text-gray-600">
            @if($assessment->jurisdiction && ! Str::contains($assessment->getFilamentName(), $assessment->jurisdiction->name, ignoreCase: true))
                {{ $assessment->jurisdiction->name }} ·
            @endif
            {{ $summary->documents()->count() }} {{ Str::plural('policy document', $summary->documents()->count()) }}
            @if($years->isNotEmpty())
                ({{ $years->min() }}–{{ $years->max() }})
            @endif
            · {{ number_format($summary->quotationCount()) }} verified {{ Str::plural('quotation', $summary->quotationCount()) }}
        </p>
    </div>
    <x-filament::badge :color="$assessment->status->getColor()" size="lg">{{ $assessment->status->getLabel() }}</x-filament::badge>
</div>

@if(filled($assessment->description))
    <div id="assessment-overview" x-show="showOverview" x-collapse x-cloak>
        <p class="text-sm leading-relaxed whitespace-pre-line text-gray-800">{{ $assessment->description }}</p>
    </div>
@endif
