@props([
    'profile',
])

{{-- How an aggregate score is made up: highest alignment, the exemplary bonus and the regressive deduction. --}}
<span {{ $attributes->class(['text-xs text-gray-600']) }}>
    @if($profile->scored() === 0)
        Nothing scored yet
    @else
        <span title="Highest alignment score found">{{ $profile->highestAlignment() }} highest alignment</span>
        @if($profile->hasExemplary())
            <span title="At least one quotation is exemplary">· +1 exemplary</span>
        @endif
        @if($profile->mostSevereRegressive() < 0)
            <span class="text-danger-700" title="Most severe regressive score found">· {{ $profile->mostSevereRegressive() }} regressive</span>
        @endif
    @endif
</span>
