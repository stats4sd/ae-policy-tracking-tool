@props([
    'profile',
    'height' => 'h-3',
])

@use('App\Support\Dashboard\ScoreProfile')

{{--
    The mix of scores of a set of quotations, most regressive on the left. Constraints and unscored quotations are not in the bar.
    Every score that occurs keeps a visible sliver, because one regressive quotation among hundreds still lowers the aggregate score.
--}}
@php
    $title = collect($profile->counts)
        ->filter()
        ->map(fn ($count, $score) => ScoreProfile::signed($score).': '.$count)
        ->implode(' · ');
@endphp

<div {{ $attributes->class(["flex w-full overflow-hidden rounded-sm score-bg-none {$height}"]) }}
     title="{{ $title ?: 'No scored quotations' }}">
    @foreach($profile->counts as $score => $count)
        @if($count > 0)
            <span class="block h-full min-w-1 score-bg-{{ ScoreProfile::slug($score) }}" style="flex: {{ $count }} 1 0%"></span>
        @endif
    @endforeach
</div>
