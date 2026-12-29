{{-- Headline figures --}}
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
    <div class="border border-gray-200 bg-white p-4" title="Mean of the five recommendation scores, each from -4 to +5">
        <div class="flex items-center gap-2">
            <span class="text-2xl font-semibold text-gray-900 tabular-nums">{{ $summary->index() === null ? '–' : number_format($summary->index(), 1) }}</span>
            <span class="text-sm text-gray-500">of 5</span>
        </div>
        <div class="mt-1 text-sm text-gray-600">policy index: mean of the five recommendation scores</div>
    </div>
    <x-dashboard.stat :value="$summary->priorityActionsWithEvidence()->count()" :of="$summary->priorityActions()->count()" label="priority actions with evidence"/>
    <x-dashboard.stat :value="number_format($summary->overall()->supportive())" label="supportive quotations"/>
    <x-dashboard.stat :value="number_format($summary->overall()->regressive())" label="regressive quotations"/>
    <x-dashboard.stat :value="number_format($summary->overall()->constraints)" label="constraints named by the policies"/>
</div>
