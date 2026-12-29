@props([
    'score',
])

{{-- One score, from -4 to 5, as a coloured chip. Null shows an empty chip: no evidence. --}}
@php
    $class = $score === null ? 'none' : ($score < 0 ? 'n'.abs($score) : $score);
    $text = $score !== null && ($score <= -3 || $score >= 3) ? 'score-text-light' : 'score-text-dark';
@endphp

<span {{ $attributes->class(["inline-flex items-center justify-center rounded-sm font-mono text-xs score-bg-{$class} {$text}"]) }}>
    @if($score !== null)
        {{ $score > 0 ? '+' : '' }}{{ $score }}
    @endif
</span>
