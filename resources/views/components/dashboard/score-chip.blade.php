@props([
    'score',
])

@use('App\Support\Dashboard\ScoreProfile')

{{-- One score, from -4 to 5, as a coloured chip. Null shows an empty chip: no evidence. --}}
@php
    $text = $score !== null && ($score <= -3 || $score >= 3) ? 'score-text-light' : 'score-text-dark';
@endphp

<span {{ $attributes->class(["inline-flex items-center justify-center rounded-sm font-mono text-xs score-bg-".ScoreProfile::slug($score)." {$text}"]) }}>
    @if($score !== null)
        {{ ScoreProfile::signed($score) }}
    @endif
</span>
