{{-- Priority action grid --}}
<x-filament::section class="header-dark dash-section" heading="PRIORITY ACTIONS"
                     description="Score and score mix of each priority action of this assessment. Select one to see the detail.">
    <div class="space-y-3 overflow-x-auto">
        @foreach($summary->recommendations() as $recommendation)
            <div class="grid min-w-[640px] grid-cols-[11rem_1fr] items-center gap-3">
                <div class="text-sm">
                    <span class="font-mono text-xs text-gray-500">Rec {{ $recommendation->code ?: $recommendation->id }}</span>
                    <div class="font-medium text-gray-800">{{ $recommendation->display_title }}</div>
                </div>
                <div class="flex flex-wrap gap-2">
                    @forelse($summary->priorityActions($recommendation) as $priorityAction)
                        @php($profile = $summary->profileOf($priorityAction))
                        <button type="button"
                                wire:key="priority-action-{{ $priorityAction->id }}"
                                wire:click="selectPriorityAction('{{ $priorityAction->code }}')"
                                title="PA {{ $priorityAction->code }}: {{ $priorityAction->display_name }}"
                                @class([
                                    'flex h-16 w-28 flex-col justify-between border p-1.5 text-left',
                                    'border-gray-200 bg-white hover:border-primary-400' => $profile->hasEvidence(),
                                    'dash-gap-cell border-gray-200' => ! $profile->hasEvidence(),
                                    'ring-2 ring-primary-600 ring-offset-1' => $priorityAction->is($this->selectedPriorityAction),
                                ])>
                            <span class="flex items-center justify-between font-mono text-xs">
                                {{ $priorityAction->code }}
                                @if($profile->scored() > 0)
                                    <x-dashboard.score-chip :score="$profile->score()" class="h-4 w-7"/>
                                @endif
                            </span>
                            @if($profile->hasEvidence())
                                <x-dashboard.score-bar :profile="$profile" height="h-3"/>
                                <span class="text-[10px] text-gray-500">{{ $profile->total() }} in {{ $summary->documentCountOf($priorityAction) }} {{ Str::plural('doc', $summary->documentCountOf($priorityAction)) }}</span>
                            @else
                                <span class="text-[10px] text-gray-500">no evidence</span>
                            @endif
                        </button>
                    @empty
                        <span class="text-xs text-gray-500">This assessment has no priority actions under this recommendation.</span>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
</x-filament::section>
