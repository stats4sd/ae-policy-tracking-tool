@use('App\Filament\App\Pages\Summary')
@use('App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource')

@php
    $span = max(1, $timeline['to'] - $timeline['from']);
    $pct = fn (int $year): float => round(($year - $timeline['from']) / $span * 100, 2);
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Header --}}
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h2 class="text-xl font-semibold text-gray-900">{{ $assessment->title }}</h2>
                <p class="text-sm text-gray-600">
                    @if($assessment->jurisdiction?->name)
                        {{ $assessment->jurisdiction->name }} ·
                    @endif
                    {{ number_format($team['members']) }} {{ Str::plural('team member', $team['members']) }}
                    @if($team['pending_invites'] > 0)
                        · {{ number_format($team['pending_invites']) }} pending {{ Str::plural('invite', $team['pending_invites']) }}
                    @endif
                </p>
            </div>
            @if($assessment->status)
                <x-filament::badge :color="$assessment->status->getColor()" size="lg">{{ $assessment->status->getLabel() }}</x-filament::badge>
            @endif
        </div>

        {{-- Progress --}}
        <x-filament::section class="header-dark dash-section" heading="PROGRESS" description="What is done and what is left in this assessment">
            <ol @class([
                'grid gap-4 sm:grid-cols-3',
                'lg:grid-cols-6' => count($steps) >= 6,
                'lg:grid-cols-5' => count($steps) < 6,
            ])>
                @foreach($steps as $step)
                    <li>
                        <a href="{{ $step['url'] }}" class="flex flex-col items-center gap-2 text-center">
                            <span @class([
                                'flex h-10 w-10 items-center justify-center rounded-full text-sm font-semibold',
                                'bg-primary-600 text-white' => $step['state'] === 'done',
                                'bg-info-600 text-white' => $step['state'] === 'current',
                                'bg-gray-200 text-gray-600' => $step['state'] === 'todo',
                            ])>
                                @if($step['state'] === 'done')
                                    <x-filament::icon icon="heroicon-m-check" class="h-5 w-5"/>
                                @else
                                    {{ $loop->iteration }}
                                @endif
                            </span>
                            <span class="text-sm font-semibold text-gray-800">{{ $step['label'] }}</span>
                            <span class="text-xs text-gray-500">{{ $step['detail'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </x-filament::section>

        {{-- Outstanding work --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($outstanding as $item)
                <x-dashboard.stat :value="number_format($item['count'])" :label="$item['label']"/>
            @endforeach
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Review work by priority action --}}
            <x-filament::section class="header-dark dash-section" heading="EXTRACT REVIEW BY PRIORITY ACTION" description="Where the remaining review and scoring work is">
                @if($byPriorityAction->isEmpty())
                    <p class="text-sm text-gray-600">
                        @if($counts['verified'] + $counts['to_review'] === 0)
                            There are no extracts yet. Add policy documents and run the searches, or import a coded project.
                        @else
                            Nothing outstanding: every automatic extract is reviewed and every verified quotation is scored.
                        @endif
                    </p>
                @else
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                                <th class="py-2 font-medium">Priority action</th>
                                <th class="py-2 text-right font-medium">To review</th>
                                <th class="py-2 text-right font-medium">Not scored</th>
                                <th class="py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($byPriorityAction as $row)
                                <tr class="border-b border-gray-100 last:border-0">
                                    <td class="py-2">
                                        <span class="font-mono">{{ $row['code'] }}</span>
                                        <span class="text-gray-700">{{ $row['short_name'] }}</span>
                                    </td>
                                    <td class="py-2 text-right tabular-nums">{{ number_format($row['to_review']) }}</td>
                                    <td class="py-2 text-right tabular-nums">{{ number_format($row['unscored']) }}</td>
                                    <td class="py-2 text-right">
                                        <x-filament::link :href="$row['url']" size="sm">Open</x-filament::link>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>

            {{-- Statements and recommended actions --}}
            <x-filament::section class="header-dark dash-section" heading="STATEMENTS AND RECOMMENDED ACTIONS">
                <div class="space-y-3 text-sm">
                    @if($missingStatements->isNotEmpty())
                        <p>
                            <span class="font-semibold">Priority actions with evidence but no statement:</span>
                            @foreach($missingStatements as $priorityAction)
                                <x-filament::badge color="gray" class="ml-1 inline-flex font-mono" :tooltip="$priorityAction['short_name']">{{ $priorityAction['code'] }}</x-filament::badge>
                            @endforeach
                        </p>
                    @elseif($counts['statements'] > 0)
                        <p class="text-gray-600">Every priority action with evidence has a statement.</p>
                    @else
                        <p class="text-gray-600">No statements yet. Statements are written from the verified quotations of a priority action.</p>
                    @endif

                    <p class="text-gray-600">
                        @if($counts['recommended_actions'] > 0)
                            {{ number_format($counts['recommended_actions']) }} recommended {{ Str::plural('action', $counts['recommended_actions']) }} written. They are shown at the top of the summary.
                        @else
                            No recommended actions written yet. They are shown at the top of the summary.
                        @endif
                    </p>

                    <div class="flex flex-wrap gap-2">
                        <x-filament::button tag="a" :href="Summary::getUrl()" size="sm" icon="heroicon-o-chart-bar">
                            View summary
                        </x-filament::button>
                        <x-filament::button tag="a" :href="Summary::getUrl(['prep' => 1])" size="sm" color="gray" icon="heroicon-o-pencil-square">
                            Write recommended actions
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        </div>

        {{-- Policy timeline --}}
        <x-filament::section class="header-dark dash-section" heading="POLICY DOCUMENTS OVER TIME" description="How current is the policy framework that was reviewed?">
            @if(count($timeline['documents']) > 0)
                <div class="overflow-y-auto pr-2" style="max-height: 24rem">
                    <div class="space-y-2">
                        @foreach($timeline['documents'] as $document)
                            <div class="grid grid-cols-[11rem_1fr] items-center gap-2 text-sm sm:grid-cols-[16rem_1fr]">
                                <span class="truncate text-gray-700" title="{{ $document['title'] }}">{{ $document['title'] }}</span>
                                <div class="relative h-3 bg-gray-100">
                                    <div @class(['absolute inset-y-0', 'bg-gray-400' => $document['expired'], 'bg-primary-600' => ! $document['expired']])
                                         style="left: {{ $pct($document['year']) }}%; width: {{ $pct($document['end']) - $pct($document['year']) }}%; min-width: 2px"
                                         title="{{ $document['year'] }} to {{ $document['end_year'] ?? 'ongoing' }}"></div>
                                    <div class="absolute -inset-y-1 w-0.5 bg-orange-title" style="left: {{ $pct($timeline['assessment_year']) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="sticky bottom-0 grid grid-cols-[11rem_1fr] gap-2 bg-white pt-2 sm:grid-cols-[16rem_1fr]">
                        <span></span>
                        <div class="relative h-4 font-mono text-[10px] text-gray-500">
                            @foreach($timeline['ticks'] as $tick)
                                <span class="absolute" style="left: {{ $pct($tick) }}%; transform: translateX({{ $loop->first ? '0' : ($loop->last && $tick === $timeline['to'] ? '-100%' : '-50%') }})">{{ $tick }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
                <p class="mt-3 text-xs text-gray-500">
                    Green: in force in {{ $timeline['assessment_year'] }}, the assessment year (orange line). Grey: ended before it. A document without an end year runs to today.
                </p>
            @else
                <p class="text-sm text-gray-600">
                    @if($counts['documents'] === 0)
                        No policy documents yet.
                    @else
                        No policy document has a year recorded, so there is nothing to draw.
                    @endif
                </p>
            @endif

            @if($timeline['without_year'] > 0)
                <p class="mt-2 text-xs text-gray-500">
                    {{ number_format($timeline['without_year']) }} {{ Str::plural('document', $timeline['without_year']) }} {{ $timeline['without_year'] === 1 ? 'has' : 'have' }} no year recorded.
                    <x-filament::link :href="PolicyDocumentResource::getUrl('index')" size="sm">Open the policy documents</x-filament::link>
                </p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
