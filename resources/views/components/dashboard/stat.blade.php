@props([
    'value',
    'label',
])

<div {{ $attributes->class(['border border-gray-200 bg-white p-4']) }}>
    <div class="text-2xl font-semibold text-gray-900 tabular-nums">
        {{ $value }}
    </div>
    <div class="mt-1 text-sm text-gray-600">{{ $label }}</div>
</div>
