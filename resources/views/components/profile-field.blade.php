@props([
    'label',
    'required' => false,
])

<div {{ $attributes->class('profile-field') }}>
    <label class="profile-field-label">
        {{ $label }}@if($required)<span class="text-red-500"> *</span>@endif
    </label>
    <div class="profile-field-control">
        {{ $slot }}
    </div>
</div>
