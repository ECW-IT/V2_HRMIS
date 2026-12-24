@props([
    'suggestions' => [],
    'value' => '',
    'disabled' => false,
    'model' => 'gnDivision',
    'district' => '',
    'inputClass' => 'w-full rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500',
])

@php
    $options = collect($suggestions)
        ->map(fn ($name) => [
            'id' => (string) $name,
            'label' => (string) $name,
        ])
        ->values()
        ->all();
    $fallbackPlaceholder = $district !== '' && $district !== null
        ? 'No GN list for this district — type the name'
        : 'Select a district first';
@endphp

@if (count($options) > 0)
    <x-searchable-select
        :model="$model"
        :value="$value"
        :options="$options"
        :disabled="$disabled"
        :input-class="$inputClass"
        :match-prefix="true"
        empty-label="Select GN division"
        search-placeholder="Search GN division"
        aria-label="GN division"
    />
@else
    <input
        wire:model="{{ $model }}"
        type="text"
        maxlength="100"
        @disabled($disabled)
        placeholder="{{ $disabled ? '' : $fallbackPlaceholder }}"
        {{ $attributes->class([$inputClass, 'bg-gray-100' => $disabled]) }}
    />
@endif
