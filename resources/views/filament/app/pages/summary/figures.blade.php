@use('App\Support\Dashboard\ScoreProfile')

@php($index = $summary->index())
@php($lowest = min(ScoreProfile::SCALE))
@php($span = max(ScoreProfile::SCALE) - $lowest)

{{-- Headline figures --}}
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="border border-gray-200 bg-white p-4" title="Mean of the five recommendation scores, each from {{ $lowest }} to +{{ $lowest + $span }}">
        <div class="text-2xl font-semibold text-gray-900 tabular-nums">{{ $index === null ? '–' : number_format($index, 1) }}</div>
        <div class="mt-1 text-sm text-gray-600">policy index: mean of the five recommendation scores</div>
        {{-- The scale of the index, one step per score, with a marker where the index sits. --}}
        <div class="relative mt-3">
            <div class="flex h-2 overflow-hidden rounded-sm">
                @foreach(ScoreProfile::SCALE as $score)
                    <span class="h-full flex-1 score-bg-{{ ScoreProfile::slug($score) }}"></span>
                @endforeach
            </div>
            @if($index !== null)
                <span class="absolute -top-1 h-4 w-1 -translate-x-1/2 rounded-sm bg-gray-900 ring-2 ring-white"
                      style="left: {{ round(($index - $lowest) / $span * 100, 1) }}%"></span>
            @endif
        </div>
        <div class="relative mt-1 h-4 font-mono text-[11px] text-gray-500">
            <span class="absolute left-0">{{ $lowest }}</span>
            <span class="absolute -translate-x-1/2" style="left: {{ round(-$lowest / $span * 100, 1) }}%">0</span>
            <span class="absolute right-0">+{{ $lowest + $span }}</span>
        </div>
    </div>
    <x-dashboard.stat :value="number_format($summary->overall()->supportive())" label="supportive quotations"/>
    <x-dashboard.stat :value="number_format($summary->overall()->regressive())" label="regressive quotations"/>
    <x-dashboard.stat :value="number_format($summary->overall()->constraints)" label="constraints named by the policies"/>
</div>
