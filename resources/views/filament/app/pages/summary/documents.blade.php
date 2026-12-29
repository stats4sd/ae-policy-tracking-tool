@use('App\Filament\App\Pages\Summary')
@use('App\Filament\App\Resources\PolicyDocuments\PolicyDocumentResource')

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
                @foreach($this->documents as $document)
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
    @if($summary->documents()->count() > Summary::DOCUMENT_LIMIT)
        <button type="button" class="mt-2 text-xs text-primary-600 hover:underline" wire:click="$toggle('allDocuments')">
            {{ $this->allDocuments ? 'Show the '.Summary::DOCUMENT_LIMIT.' with the most evidence' : "Show all {$summary->documents()->count()} documents" }}
        </button>
    @endif
</x-filament::section>
