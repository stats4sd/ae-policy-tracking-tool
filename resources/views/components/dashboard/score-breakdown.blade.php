@props([
    'profile',
])

@use('App\Support\Dashboard\ScoreProfile')

{{-- How an aggregate score is made up, as a sum: highest alignment, the exemplary bonus and the regressive deduction. --}}
@php
    $explanation = collect([
        "Highest alignment score found: {$profile->highestAlignment()}",
        $profile->hasExemplary() ? 'plus 1 because at least one quotation is exemplary' : null,
        $profile->mostSevereRegressive() < 0 ? 'minus '.abs($profile->mostSevereRegressive()).' for the most severe regressive score found' : null,
    ])->filter()->implode(', ');
@endphp

<span {{ $attributes->class(['font-mono text-xs whitespace-nowrap text-gray-600', 'cursor-help' => $profile->scored() > 0]) }}
      @if($profile->scored() > 0) title="{{ $explanation }}." @endif>
    @if($profile->scored() === 0)
        Nothing scored yet
    @else
        {{ $profile->highestAlignment() }}
        @if($profile->hasExemplary())
            + 1
        @endif
        @if($profile->mostSevereRegressive() < 0)
            <span class="text-danger-700">− {{ abs($profile->mostSevereRegressive()) }}</span>
        @endif
        = <span class="font-semibold text-gray-900">{{ ScoreProfile::signed($profile->score()) }}</span>
    @endif
</span>
