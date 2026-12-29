@use('App\Enums\OpeningType')
@use('App\Models\Score')
@use('App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource')

{{-- Priority action detail --}}
@php($selected = $this->selectedPriorityAction)

@if($selected)
    @php($profile = $summary->profileOf($selected))
    @php($selectedDocumentCount = $summary->documentCountOf($selected))
    @php($scores = Score::scaleNames())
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
                                        <x-dashboard.score-chip :score="$score" @class(['h-5 w-full', 'opacity-40' => $count === 0])/>
                                        <div @class(['mt-0.5 text-xs tabular-nums', $count === 0 ? 'text-gray-300' : 'text-gray-600'])>{{ $count }}</div>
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
                                @foreach($this->selectedDocuments as $document)
                                    @php($documentProfile = $summary->profileOf($document, $selected))
                                    <div class="grid grid-cols-[20rem_1fr_2.5rem_2rem] items-center gap-2 text-sm">
                                        <a class="truncate text-gray-700 hover:text-primary-600" title="{{ $document->display_title }}"
                                           href="{{ PolicyDocumentResource::getUrl('review', ['record' => $document]) }}">{{ $document->display_title }}</a>
                                        <x-dashboard.score-bar :profile="$documentProfile" height="h-3"/>
                                        <span class="text-right text-xs tabular-nums text-gray-500">{{ $documentProfile->total() }}</span>
                                        <x-dashboard.score-chip :score="$documentProfile->scored() > 0 ? $documentProfile->score() : null" class="h-5 w-7"/>
                                    </div>
                                @endforeach
                            </div>
                            @if($selectedDocumentCount > $this->selectedDocuments->count())
                                <p class="mt-2 text-xs text-gray-500">and {{ $selectedDocumentCount - $this->selectedDocuments->count() }} more {{ Str::plural('document', $selectedDocumentCount - $this->selectedDocuments->count()) }}</p>
                            @endif
                        </div>
                        @if($this->statements->isNotEmpty())
                            <div>
                                <p class="mb-2 text-xs font-semibold uppercase text-gray-500">Statements written by the team</p>
                                <ul class="space-y-2 text-sm">
                                    @foreach($this->statements as $statement)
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
                            @foreach(OpeningType::withQuotations() as $kind)
                                <button type="button" wire:click="showEvidence('{{ $kind->value }}')"
                                        @class([
                                            'border px-2.5 py-1 text-xs font-medium',
                                            'border-gray-900 bg-gray-900 text-white' => $this->shownEvidence === $kind,
                                            'border-gray-300 bg-white text-gray-700 hover:border-gray-500' => $this->shownEvidence !== $kind,
                                        ])>
                                    {{ $kind->getEvidenceLabel() }}
                                    <span class="ml-1 font-normal tabular-nums opacity-70">{{ number_format($kind->evidenceCountIn($profile)) }}</span>
                                </button>
                            @endforeach
                        </div>
                        @if($this->quotations->isEmpty())
                            <p class="text-sm text-gray-500">No quotations of this kind for this priority action.</p>
                        @else
                            <ul class="space-y-3">
                                @foreach($this->quotations as $quotation)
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
                            @if($this->shownEvidence->evidenceCountIn($profile) > $this->quotations->count())
                                <p class="mt-2 text-xs text-gray-500">Showing {{ $this->quotations->count() }} of {{ number_format($this->shownEvidence->evidenceCountIn($profile)) }} quotations.</p>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
        </x-filament::section>
    </div>
@endif
