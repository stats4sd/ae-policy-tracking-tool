@use('App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource')

<x-filament-panels::page>
    <div class="space-y-6" x-data="{ showOverview: false }">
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
                    @if($assessment->jurisdiction)
                        {{ $assessment->jurisdiction->name }} ·
                    @endif
                    {{ $documentCount }} {{ Str::plural('policy document', $documentCount) }}
                    @if($yearRange)
                        ({{ $yearRange[0] }}–{{ $yearRange[1] }})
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

        @if($summary->quotationCount() === 0)
            <x-filament::section class="dash-section">
                <p class="text-sm text-gray-600">
                    There are no verified quotations yet. The summary fills in as quotations are verified, linked to priority actions and scored.
                </p>
            </x-filament::section>
        @else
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
                                · {{ $summary->documentCountOf($recommendation) }} {{ Str::plural('document', $summary->documentCountOf($recommendation)) }}
                                <br>
                                {{ $summary->priorityActionsWithEvidence($recommendation)->count() }} of {{ $summary->priorityActions($recommendation)->count() }} priority actions with evidence
                            </p>
                        </div>
                    @endforeach
                </div>
                <div class="mt-4 border-t border-gray-100 pt-3">
                    <x-dashboard.score-legend :scores="$scores"/>
                </div>
            </x-filament::section>
        @endif

        {{-- Recommended actions --}}
        <x-filament::section class="header-dark dash-section" heading="RECOMMENDED ACTIONS"
                             description="Concrete next steps for national policy, written by the assessment team from the openings below">
            @if($recommendedActions->isEmpty())
                <p class="text-sm text-gray-600">
                    No recommended actions have been written yet.
                    @if(! $prep)
                        Choose "Write recommended actions" to add them, starting from the openings found in the evidence.
                    @endif
                </p>
            @else
                <ol class="grid gap-4 md:grid-cols-2">
                    @foreach($recommendedActions as $action)
                        <li class="flex gap-3 border border-gray-200 bg-white p-3" wire:key="recommended-action-{{ $action->id }}">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-900 text-sm font-semibold text-white">{{ $loop->iteration }}</span>
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-filament::badge :color="$action->opening_type->getColor()" :icon="$action->opening_type->getIcon()" size="sm">
                                        {{ $action->opening_type->getLabel() }}
                                    </x-filament::badge>
                                    @if($action->priorityAction)
                                        <button type="button" class="font-mono text-xs text-gray-500 hover:text-primary-600"
                                                wire:click="selectPa('{{ $action->priorityAction->code }}', '{{ $action->opening_type->value }}')"
                                                title="Show the evidence for this priority action">
                                            PA {{ $action->priorityAction->code }} · {{ $action->priorityAction->display_name }}
                                        </button>
                                    @endif
                                </div>
                                <p class="mt-1 font-medium text-gray-900">{{ $action->title }}</p>
                                @if(filled($action->description))
                                    <p class="mt-1 whitespace-pre-line text-gray-700">{{ $action->description }}</p>
                                @endif
                                @if($action->policyDocument)
                                    <p class="mt-1 text-xs text-gray-500">
                                        Targets:
                                        <a class="underline hover:text-primary-600" href="{{ PolicyDocumentResource::getUrl('review', ['record' => $action->policyDocument]) }}">{{ $action->policyDocument->display_title }}</a>
                                    </p>
                                @endif
                                @if($prep)
                                    <div class="mt-2 flex items-center gap-3">
                                        {{ ($this->editRecommendedAction)(['id' => $action->id]) }}
                                        {{ ($this->deleteRecommendedAction)(['id' => $action->id]) }}
                                        <span class="ml-auto flex gap-1">
                                            <button type="button" wire:click="moveInList({{ $action->id }}, 'up')" @disabled($loop->first) class="text-gray-500 hover:text-gray-900 disabled:opacity-30" title="Move up">
                                                <x-filament::icon icon="heroicon-m-chevron-up" class="h-5 w-5"/>
                                            </button>
                                            <button type="button" wire:click="moveInList({{ $action->id }}, 'down')" @disabled($loop->last) class="text-gray-500 hover:text-gray-900 disabled:opacity-30" title="Move down">
                                                <x-filament::icon icon="heroicon-m-chevron-down" class="h-5 w-5"/>
                                            </button>
                                        </span>
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
            @if($prep)
                <div class="mt-4">
                    {{ $this->addRecommendedAction }}
                </div>
            @endif
        </x-filament::section>

        @if($summary->quotationCount() > 0)
            {{-- Openings found in the evidence --}}
            <x-filament::section class="header-dark dash-section" heading="OPENINGS IN THE EVIDENCE"
                                 description="Where do the scored quotations suggest potential actions? Included to help the team and partners draft the recommended actions.">
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach($openingTypes as $type)
                        @php($entries = $entryPoints[$type->value])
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
                                    @if($type === \App\Enums\OpeningType::Window)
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
                                                        wire:click="selectPa('{{ $entry->priorityAction->code }}', '{{ $type->value }}')"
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
                                            @if($prep)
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
                                @forelse($summary->priorityActions($recommendation) as $action)
                                    @php($profile = $summary->profileOf($action))
                                    <button type="button"
                                            wire:key="priority-action-{{ $action->id }}"
                                            wire:click="selectPa('{{ $action->code }}')"
                                            title="PA {{ $action->code }}: {{ $action->display_name }}"
                                            @class([
                                                'flex h-16 w-28 flex-col justify-between border p-1.5 text-left',
                                                'border-gray-200 bg-white hover:border-primary-400' => $profile->hasEvidence(),
                                                'dash-gap-cell border-gray-200' => ! $profile->hasEvidence(),
                                                'ring-2 ring-primary-600 ring-offset-1' => $action->is($selected),
                                            ])>
                                        <span class="flex items-center justify-between font-mono text-xs">
                                            {{ $action->code }}
                                            @if($profile->scored() > 0)
                                                <x-dashboard.score-chip :score="$profile->score()" class="h-4 w-7"/>
                                            @endif
                                        </span>
                                        @if($profile->hasEvidence())
                                            <x-dashboard.score-bar :profile="$profile" height="h-3"/>
                                            <span class="text-[10px] text-gray-500">{{ $profile->total() }} in {{ $summary->documentCountOf($action) }} {{ Str::plural('doc', $summary->documentCountOf($action)) }}</span>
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

            {{-- Priority action detail --}}
            @if($selected)
                @php($profile = $summary->profileOf($selected))
                @php($selectedDocumentCount = $summary->documentCountOf($selected))
                <div id="priority-action-detail" class="scroll-mt-20">
                    <x-filament::section class="header-dark dash-section" :heading="'PRIORITY ACTION '.$selected->code" :description="$selected->name">
                        @if(! $profile->hasEvidence())
                            <p class="text-sm text-gray-600">No verified evidence was found for this priority action in the documents reviewed. This is a policy gap for the assessment.</p>
                        @else
                            <div class="grid gap-6 lg:grid-cols-2">
                                <div class="space-y-4">
                                    <div>
                                        <div class="mb-2 flex items-center gap-3">
                                            <x-dashboard.score-chip :score="$profile->scored() > 0 ? $profile->score() : null" class="h-8 w-10 text-base! font-semibold"/>
                                            <x-dashboard.score-breakdown :profile="$profile"/>
                                        </div>
                                        <x-dashboard.score-bar :profile="$profile" height="h-5"/>
                                        <div class="mt-2 grid grid-cols-9 gap-1 text-center">
                                            @foreach($profile->counts as $score => $count)
                                                <div title="{{ $scores[$score] ?? '' }}">
                                                    <x-dashboard.score-chip :score="$score" class="h-5 w-full"/>
                                                    <div class="mt-0.5 text-xs tabular-nums text-gray-600">{{ $count }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <p class="mt-2 text-xs text-gray-500">
                                            {{ $profile->constraints }} {{ Str::plural('constraint', $profile->constraints) }} (not scored)
                                            @if($profile->unscored > 0)
                                                · {{ $profile->unscored }} not scored yet
                                            @endif
                                            @if($profile->commitmentShare() !== null)
                                                · {{ $profile->commitmentShare() }}% of supportive quotations stop at recognition or a plan
                                            @endif
                                        </p>
                                    </div>
                                    <div>
                                        <p class="mb-2 text-xs font-semibold uppercase text-gray-500">Documents with the most evidence</p>
                                        <div class="space-y-2">
                                            @foreach($selectedDocuments as $document)
                                                @php($documentProfile = $summary->profileOf($document, $selected))
                                                <div class="grid grid-cols-[12rem_1fr_2.5rem_2rem] items-center gap-2 text-sm">
                                                    <a class="truncate text-gray-700 hover:text-primary-600" title="{{ $document->display_title }}"
                                                       href="{{ PolicyDocumentResource::getUrl('review', ['record' => $document]) }}">{{ $document->display_title }}</a>
                                                    <x-dashboard.score-bar :profile="$documentProfile" height="h-3"/>
                                                    <span class="text-right text-xs tabular-nums text-gray-500">{{ $documentProfile->total() }}</span>
                                                    <x-dashboard.score-chip :score="$documentProfile->scored() > 0 ? $documentProfile->score() : null" class="h-5 w-7"/>
                                                </div>
                                            @endforeach
                                        </div>
                                        @if($selectedDocumentCount > $selectedDocuments->count())
                                            <p class="mt-2 text-xs text-gray-500">and {{ $selectedDocumentCount - $selectedDocuments->count() }} more {{ Str::plural('document', $selectedDocumentCount - $selectedDocuments->count()) }}</p>
                                        @endif
                                    </div>
                                    @if($statements->isNotEmpty())
                                        <div>
                                            <p class="mb-2 text-xs font-semibold uppercase text-gray-500">Statements written by the team</p>
                                            <ul class="space-y-2 text-sm">
                                                @foreach($statements as $statement)
                                                    <li class="border-l-2 border-gray-300 pl-2 text-gray-800">
                                                        @if($statement->theme)
                                                            <span class="text-xs font-semibold text-gray-600">{{ $statement->theme->name }}:</span>
                                                        @endif
                                                        {{ $statement->name }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                </div>
                                <div>
                                    <div class="mb-3 flex flex-wrap gap-2">
                                        @foreach($evidenceKinds as $kind)
                                            <button type="button" wire:click="showEvidence('{{ $kind->value }}')"
                                                    @class([
                                                        'border px-2.5 py-1 text-xs font-medium',
                                                        'border-gray-900 bg-gray-900 text-white' => $evidence === $kind,
                                                        'border-gray-300 bg-white text-gray-700 hover:border-gray-500' => $evidence !== $kind,
                                                    ])>
                                                {{ $kind->getEvidenceLabel() }}
                                            </button>
                                        @endforeach
                                    </div>
                                    @if($quotations->isEmpty())
                                        <p class="text-sm text-gray-500">No quotations of this kind for this priority action.</p>
                                    @else
                                        <ul class="space-y-3">
                                            @foreach($quotations as $quotation)
                                                <li class="border border-gray-200 p-3 text-sm" wire:key="quotation-{{ $quotation->id }}">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <a class="truncate text-xs font-semibold text-gray-600 hover:text-primary-600"
                                                           href="{{ PolicyDocumentResource::getUrl('review', ['record' => $quotation->policyDocument]) }}">
                                                            {{ $quotation->policyDocument->display_title }}@if($quotation->policyDocument->year) ({{ $quotation->policyDocument->year }})@endif @if($quotation->page_number)· p. {{ $quotation->page_number }}@endif
                                                        </a>
                                                        @if($quotation->score->isConstraint())
                                                            <span class="inline-block h-3 w-3 shrink-0 rounded-sm score-bg-constraint" title="Constraint"></span>
                                                        @else
                                                            <x-dashboard.score-chip :score="$quotation->score->scalePlace()" class="h-5 w-7 shrink-0" :title="$quotation->score->name"/>
                                                        @endif
                                                    </div>
                                                    <p class="mt-1 text-gray-800">{{ Str::limit(Str::squish($quotation->extract), 420) }}</p>
                                                </li>
                                            @endforeach
                                        </ul>
                                        <p class="mt-2 text-xs text-gray-500">Up to {{ \App\Filament\App\Pages\Summary::EVIDENCE_LIMIT }} quotations are shown.</p>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </x-filament::section>
                </div>
            @endif

            {{-- Documents x recommendations --}}
            <x-filament::section class="header-dark dash-section" heading="DOCUMENTS × RECOMMENDATIONS"
                                 description="Score of each recommendation within each policy document, most evidence first">
                <div class="overflow-x-auto">
                    <table class="border-separate border-spacing-1 text-sm">
                        <thead>
                            <tr>
                                <th></th>
                                <th class="px-1 text-xs font-normal text-gray-500">Year</th>
                                @foreach($summary->recommendations() as $recommendation)
                                    <th class="px-1 font-mono text-xs font-normal text-gray-500" title="{{ $recommendation->display_title }}">R{{ $recommendation->code ?: $recommendation->id }}</th>
                                @endforeach
                                <th class="px-1 text-left text-xs font-normal text-gray-500">Score mix</th>
                                <th class="px-1 text-right text-xs font-normal text-gray-500">Quotations</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($documents as $document)
                                <tr wire:key="document-{{ $document->id }}">
                                    <th class="max-w-xs truncate pr-3 text-right text-sm font-normal text-gray-700" title="{{ $document->display_title }}">
                                        <a class="hover:text-primary-600" href="{{ PolicyDocumentResource::getUrl('review', ['record' => $document]) }}">{{ $document->display_title }}</a>
                                    </th>
                                    <td class="px-1 text-center text-xs tabular-nums text-gray-500">{{ $document->year ?? '–' }}</td>
                                    @foreach($summary->recommendations() as $recommendation)
                                        @php($cell = $summary->profileOf($document, $recommendation))
                                        <td>
                                            <x-dashboard.score-chip :score="$cell->scored() > 0 ? $cell->score() : null" class="h-7 w-10"
                                                                    :title="$cell->hasEvidence() ? $cell->total().' quotations' : 'No evidence'"/>
                                        </td>
                                    @endforeach
                                    <td class="w-40 px-1"><x-dashboard.score-bar :profile="$summary->profileOf($document)" height="h-3"/></td>
                                    <td class="px-1 text-right text-xs tabular-nums text-gray-500">{{ $summary->profileOf($document)->total() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($documentCount > $documentLimit)
                    <button type="button" class="mt-2 text-xs text-primary-600 hover:underline" wire:click="toggleAllDocuments">
                        {{ $allDocuments ? "Show the {$documentLimit} with the most evidence" : "Show all {$documentCount} documents" }}
                    </button>
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
