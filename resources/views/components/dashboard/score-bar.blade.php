@props([
    'profile',
    'height' => 'h-3',
])

@use('App\Support\Dashboard\ScoreProfile')

{{-- The mix of scores of a set of quotations, most regressive on the left. Constraints and unscored quotations are not in the bar. --}}
@php
    $scored = $profile->scored();
    $title = collect($profile->counts)
        ->filter()
        ->map(fn ($count, $score) => ScoreProfile::signed($score).': '.$count)
        ->implode(' · ');
@endphp

<div {{ $attributes->class(["flex w-full overflow-hidden rounded-sm score-bg-none {$height}"]) }}
     title="{{ $title ?: 'No scored quotations' }}">
    @foreach($profile->counts as $score => $count)
        @if($count > 0)
            <span class="block h-full score-bg-{{ ScoreProfile::slug($score) }}"
                  style="width: {{ round($count / $scored * 100, 2) }}%"></span>
        @endif
    @endforeach
</div>
