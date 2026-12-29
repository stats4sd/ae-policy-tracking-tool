@props([
    'scores',
    'constraint' => false,
])

@use('App\Support\Dashboard\ScoreProfile')

{{-- $scores is [score value => name], as given by App\Models\Score::scaleNames(). --}}
<div {{ $attributes->class(['flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-600']) }}>
    @foreach($scores as $score => $label)
        <span class="inline-flex items-center gap-1.5">
            <span class="inline-block h-3 w-3 rounded-sm score-bg-{{ ScoreProfile::slug($score) }}"></span>
            <span class="font-mono">{{ ScoreProfile::signed($score) }}</span>
            <span class="text-gray-500">{{ $label }}</span>
        </span>
    @endforeach
    @if($constraint)
        <span class="inline-flex items-center gap-1.5">
            <span class="inline-block h-3 w-3 rounded-sm score-bg-constraint"></span>
            <span class="text-gray-500">Constraint (not scored)</span>
        </span>
    @endif
    {{ $slot }}
</div>
