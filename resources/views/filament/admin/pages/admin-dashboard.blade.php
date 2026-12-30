@use('App\Filament\Admin\Resources\Assessments\AssessmentResource')

@php
    $formatMedian = fn (?float $median) => $median === null ? '-' : (($median > 0 ? '+' : '').rtrim(rtrim(number_format($median, 1), '0'), '.'));
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-dashboard.stat
                :value="number_format($stats['assessments'])"
                :label="'assessments in '.$stats['jurisdictions'].' '.Str::plural('jurisdiction', $stats['jurisdictions']).' ('.$stats['countries'].' '.Str::plural('country', $stats['countries']).')'"
            />
            <div class="border border-gray-200 bg-white p-4">
                <div class="flex flex-wrap gap-2">
                    @foreach($statuses as $statusOption)
                        <x-filament::badge :color="$statusOption->getColor()">{{ $stats['by_status'][$statusOption->value] }} {{ $statusOption->getLabel() }}</x-filament::badge>
                    @endforeach
                </div>
                <div class="mt-2 text-sm text-gray-600">assessments by status</div>
            </div>
            <x-dashboard.stat :value="number_format($stats['documents'])" label="policy documents"/>
            <x-dashboard.stat :value="number_format($stats['quotations'])" label="verified quotations"/>
        </div>

        <x-filament::section class="header-dark dash-section" heading="ASSESSMENTS" description="Evidence and scores of every assessment. R1 to R5 are the scores of the five CFS recommendations. The index is their mean.">
            <x-slot name="afterHeader">
                <x-filament::tabs>
                    <x-filament::tabs.item :active="$selectedStatus === null" wire:click="$set('status', 'all')">All</x-filament::tabs.item>
                    @foreach($statuses as $statusOption)
                        <x-filament::tabs.item :active="$selectedStatus === $statusOption" wire:click="$set('status', '{{ $statusOption->value }}')">{{ $statusOption->getLabel() }}</x-filament::tabs.item>
                    @endforeach
                </x-filament::tabs>
            </x-slot>

            @if($rows->isEmpty())
                <p class="text-sm text-gray-500">
                    @if($stats['assessments'] === 0)
                        There are no assessments yet.
                    @else
                        No assessments have this status.
                    @endif
                </p>
            @else
                <div class="-mx-6 -my-6 overflow-x-auto">
                    <table class="w-full min-w-[1150px] text-sm">
                        <thead class="bg-gray-50">
                            <tr class="text-left text-xs text-gray-500">
                                <th class="px-4 py-2 font-medium">Assessment</th>
                                <th class="px-4 py-2 font-medium">Status</th>
                                <th class="px-4 py-2 text-right font-medium">Documents</th>
                                <th class="px-4 py-2 text-right font-medium">Verified quotations</th>
                                <th class="px-4 py-2 text-right font-medium" title="Priority actions of this assessment with at least one verified quotation, out of all its priority actions">Priority actions with evidence</th>
                                @foreach($recommendationHeadings as $heading)
                                    <th class="px-1 py-2 text-center font-mono font-medium" title="{{ $heading['short_title'] }}">{{ $heading['label'] }}</th>
                                @endforeach
                                <th class="px-4 py-2 text-right font-medium" title="Mean of the five recommendation scores">Index</th>
                                <th class="px-4 py-2 font-medium">Score mix</th>
                                <th class="px-4 py-2 text-right font-medium">Recommended actions</th>
                                <th class="px-4 py-2 font-medium">Last activity</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($rows as $row)
                                <tr class="hover:bg-gray-50" wire:key="assessment-{{ $row['id'] }}">
                                    <td class="px-4 py-3">
                                        <a href="{{ AssessmentResource::getUrl('view', ['record' => $row['id']]) }}" class="font-medium text-primary-700 hover:underline">{{ $row['title'] }}</a>
                                        <div class="text-xs text-gray-500">
                                            {{ $row['jurisdiction'] ?? 'No jurisdiction' }}@if($row['country'] && $row['country'] !== $row['jurisdiction']), {{ $row['country'] }}@endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <x-filament::badge :color="$row['status']->getColor()">{{ $row['status']->getLabel() }}</x-filament::badge>
                                    </td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['documents']) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['quotations']) }}</td>
                                    <td class="px-4 py-3 text-right font-mono">{{ $row['priority_actions_with_evidence'] }}/{{ $row['priority_actions'] }}</td>
                                    @foreach($recommendationHeadings as $recommendationId => $heading)
                                        <td class="px-1 py-3 text-center">
                                            <x-dashboard.score-chip
                                                :score="$row['recommendations'][$recommendationId]['score'] ?? null"
                                                class="h-6 w-8"
                                                :title="$heading['short_title'].(($row['recommendations'][$recommendationId]['score'] ?? null) === null ? ': no scored quotations' : '')"
                                            />
                                        </td>
                                    @endforeach
                                    <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ $row['index'] === null ? '-' : number_format($row['index'], 1) }}</td>
                                    <td class="px-4 py-3">
                                        <x-dashboard.score-bar :profile="$row['overall']" height="h-3" class="w-36"/>
                                    </td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ $row['recommended_actions'] }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        {{ $row['last_activity']->format('j M Y') }}
                                        @if($portfolio->isStalled($row))
                                            <x-filament::badge color="danger" size="sm" class="mt-1">stalled</x-filament::badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-dashboard.score-legend :scores="$scoreNames" :aggregate="true" :constraint="true"/>

        <div class="grid gap-6 lg:grid-cols-3">
            <x-filament::section class="header-dark dash-section" heading="NEEDS ATTENTION" description="Stalled means In Progress with no activity for {{ $stalledAfterDays }} days or more">
                @if($signals->isEmpty())
                    <p class="text-sm text-gray-500">Nothing needs attention.</p>
                @else
                    <ul class="space-y-3 text-sm">
                        @foreach($signals as $signal)
                            <li class="flex items-start gap-2">
                                <x-filament::badge :color="$signal['color']" size="sm" class="shrink-0">{{ $signal['label'] }}</x-filament::badge>
                                <span class="text-gray-700">
                                    <a href="{{ AssessmentResource::getUrl('view', ['record' => $signal['assessment_id']]) }}" class="font-medium hover:underline">{{ $signal['title'] }}</a>: {{ $signal['detail'] }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>

            <x-filament::section class="header-dark dash-section lg:col-span-2" heading="ACROSS ASSESSMENTS, BY RECOMMENDATION" description="Dropped assessments are left out. Each assessment has its own priority actions, so assessments are compared by CFS recommendation.">
                @if($byRecommendation->isEmpty())
                    <p class="text-sm text-gray-500">There are no recommendations to compare.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[640px] text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-left text-xs text-gray-500">
                                    <th class="py-2 pr-3 font-medium">Recommendation</th>
                                    <th class="px-3 py-2 text-right font-medium">Assessments with evidence</th>
                                    <th class="px-3 py-2 text-center font-medium" title="Lowest, median and highest recommendation score among the assessments with scored quotations">Score: lowest / median / highest</th>
                                    <th class="px-3 py-2 text-right font-medium">Assessments with regressive quotations</th>
                                    <th class="py-2 pl-3 font-medium">Score mix</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($byRecommendation as $recommendation)
                                    <tr class="border-b border-gray-100 last:border-0">
                                        <td class="py-2 pr-3">
                                            <span class="font-mono text-xs text-gray-500">{{ $recommendation['label'] }}</span>
                                            {{ $recommendation['short_title'] }}
                                        </td>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ $recommendation['with_evidence'] }} of {{ $recommendation['assessments'] }}</td>
                                        <td class="px-3 py-2">
                                            @if($recommendation['lowest'] === null)
                                                <div class="text-center text-gray-400">-</div>
                                            @else
                                                <div class="flex items-center justify-center gap-2">
                                                    <x-dashboard.score-chip :score="$recommendation['lowest']" class="h-6 w-8"/>
                                                    <span class="w-8 text-center font-mono text-xs">{{ $formatMedian($recommendation['median']) }}</span>
                                                    <x-dashboard.score-chip :score="$recommendation['highest']" class="h-6 w-8"/>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ $recommendation['with_regressive'] }}</td>
                                        <td class="py-2 pl-3">
                                            <x-dashboard.score-bar :profile="$recommendation['profile']" height="h-3" class="w-36"/>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        </div>

        <x-filament::section>
            This panel is visible to all admin users. Here, you can review and edit the core components of the assessment tool through the "Lookup Lists" pages, and manage user accounts and assessment teams through the "User Management" pages.
        </x-filament::section>
    </div>
</x-filament-panels::page>
