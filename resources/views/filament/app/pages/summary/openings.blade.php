@use('App\Enums\OpeningType')
@use('App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource')

{{-- Openings found in the evidence --}}
<x-filament::section class="header-dark dash-section" heading="OPENINGS IN THE EVIDENCE"
                     description="Where do the scored quotations suggest potential actions? Included to help the team and partners draft the recommended actions.">
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach(OpeningType::cases() as $type)
            @php($entries = $this->entryPoints[$type->value])
            <div class="border border-gray-200 bg-white p-3" x-data="{ all: false }" wire:key="opening-{{ $type->value }}">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <x-filament::badge :color="$type->getColor()" :icon="$type->getIcon()">{{ $type->getLabel() }}</x-filament::badge>
                        <p class="mt-1 text-xs text-gray-600">{{ $type->getDescription() }}</p>
                        @if(! $type->isReportHeading())
                            <p class="text-[10px] uppercase tracking-wide text-gray-400">Suggested by the tool</p>
                        @endif
                    </div>
                    <span class="text-lg font-semibold text-gray-900 tabular-nums">{{ $entries->count() }}</span>
                </div>
                @if($entries->isEmpty())
                    <p class="mt-3 text-xs text-gray-500">
                        @if($type === OpeningType::Window)
                            None found. This needs the end year of each policy document.
                        @else
                            None found.
                        @endif
                    </p>
                @else
                    <ul class="mt-3 divide-y divide-gray-100 text-sm">
                        @foreach($entries as $entry)
                            <li class="py-2" @if($loop->index >= 3) x-show="all" x-cloak @endif>
                                @if($entry->priorityAction)
                                    <button type="button" class="text-left font-medium text-gray-900 hover:text-primary-600"
                                            wire:click="selectPriorityAction('{{ $entry->priorityAction->code }}', '{{ $type->value }}')"
                                            x-on:click="document.getElementById('priority-action-detail')?.scrollIntoView({ behavior: 'smooth' })"
                                            title="Show the evidence">
                                        <span class="font-mono text-xs text-gray-500">PA {{ $entry->priorityAction->code }}</span>
                                        {{ $entry->title() }}
                                    </button>
                                @else
                                    <a class="font-medium text-gray-900 hover:text-primary-600"
                                       href="{{ PolicyDocumentResource::getUrl('review', ['record' => $entry->policyDocument]) }}">{{ $entry->title() }}</a>
                                @endif
                                <p class="text-xs text-gray-600">{{ $entry->headline }}</p>
                                @if($this->canEditRecommendedActions())
                                    <div class="mt-1">
                                        {{ ($this->addRecommendedAction)([
                                            'opening_type' => $type->value,
                                            'title' => $entry->suggestion,
                                            'priority_action_id' => $entry->priorityAction?->id,
                                            'policy_document_id' => $entry->policyDocument?->id,
                                        ])->label('Write an action for this')->link()->size('xs') }}
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if($entries->count() > 3)
                        <button type="button" class="mt-1 text-xs text-primary-600 hover:underline" x-on:click="all = ! all"
                                x-text="all ? 'Show fewer' : 'Show all {{ $entries->count() }}'"></button>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
</x-filament::section>
