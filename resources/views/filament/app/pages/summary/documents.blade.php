@use('App\Filament\App\Pages\Summary')
@use('App\Models\Score')
@use('App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource')

{{-- Documents x recommendations --}}
<x-filament::section class="header-dark dash-section" heading="DOCUMENTS × RECOMMENDATIONS"
                     description="Score of each recommendation within each policy document, most evidence first">
    <div class="overflow-x-auto">
        <table class="border-separate border-spacing-1 text-sm">
            <thead>
                <tr class="align-bottom">
                    <th></th>
                    <th class="px-1 text-xs font-normal text-gray-500">Year</th>
                    @foreach($summary->recommendations() as $recommendation)
                        <th class="w-24 px-1 text-xs leading-tight font-normal text-gray-500" title="{{ $recommendation->name }}">
                            <span class="block font-mono">R{{ $recommendation->code ?: $recommendation->id }}</span>
                            {{ $recommendation->display_title }}
                        </th>
                    @endforeach
                    <th class="px-1 text-left text-xs font-normal text-gray-500">Score mix</th>
                    <th class="px-1 text-right text-xs font-normal text-gray-500">Quotations</th>
                </tr>
            </thead>
            <tbody>
                @foreach($this->documents as $document)
                    <tr class="h-8" wire:key="document-{{ $document->id }}">
                        <th class="max-w-xs pr-3 text-right text-sm font-normal text-gray-700" title="{{ $document->display_title }}">
                            <a class="block truncate hover:text-primary-600" href="{{ PolicyDocumentResource::getUrl('review', ['record' => $document]) }}">{{ $document->display_title }}</a>
                        </th>
                        <td class="px-1 text-center text-xs tabular-nums text-gray-500">{{ $document->year ?? '–' }}</td>
                        @foreach($summary->recommendations() as $recommendation)
                            @php($cell = $summary->profileOf($document, $recommendation))
                            <td class="text-center leading-none">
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
    <div class="mt-3 border-t border-gray-100 pt-3">
        <x-dashboard.score-legend :scores="Score::scaleNames()" :aggregate="true" :compact="true"/>
    </div>
    @if($summary->documents()->count() > Summary::DOCUMENT_LIMIT)
        <button type="button" class="mt-2 text-xs text-primary-600 hover:underline" wire:click="$toggle('allDocuments')">
            {{ $this->allDocuments ? 'Show the '.Summary::DOCUMENT_LIMIT.' with the most evidence' : "Show all {$summary->documents()->count()} documents" }}
        </button>
    @endif
</x-filament::section>
