@props([
    'scores',
    'constraint' => false,
    'aggregate' => false,
    'compact' => false,
])

@use('App\Support\Dashboard\ScoreProfile')

{{--
    $scores is [score value => name], as given by App\Models\Score::scaleNames().
    "aggregate" adds the two things only an aggregate score can show: 0 and no evidence.
    "compact" leaves the names of the scores to the tooltips.
--}}
<div {{ $attributes->class(['flex flex-wrap items-center gap-y-1 text-xs text-gray-600', $compact ? 'gap-x-2' : 'gap-x-4']) }}>
    @foreach($scores as $score => $label)
        <span class="inline-flex items-center gap-1.5" @if($compact) title="{{ $label }}" @endif>
            <span class="inline-block h-3 w-3 rounded-sm score-bg-{{ ScoreProfile::slug($score) }}"></span>
            <span class="font-mono">{{ ScoreProfile::signed($score) }}</span>
            @unless($compact)
                <span class="text-gray-500">{{ $label }}</span>
            @endunless
        </span>
    @endforeach
    @if($aggregate)
        <span @class(['inline-flex items-center gap-1.5', 'ml-2' => $compact]) title="The highest alignment score and the most severe regressive score are the same size">
            <span class="inline-block h-3 w-3 rounded-sm score-bg-0"></span>
            <span class="font-mono">0</span>
            <span class="text-gray-500">Support cancelled by a regressive score</span>
        </span>
        <span @class(['inline-flex items-center gap-1.5', 'ml-2' => $compact])>
            <span class="inline-block h-3 w-3 rounded-sm border border-gray-200 score-bg-none"></span>
            <span class="text-gray-500">No evidence</span>
        </span>
    @endif
    @if($constraint)
        <span class="inline-flex items-center gap-1.5">
            <span class="inline-block h-3 w-3 rounded-sm score-bg-constraint"></span>
            <span class="text-gray-500">Constraint (not scored)</span>
        </span>
    @endif
    {{ $slot }}
</div>
