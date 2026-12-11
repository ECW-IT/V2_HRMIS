@props([
    'on' => false,
    'label' => 'Toggle',
    'disabled' => false,
])

@php
    $on = (bool) $on;
    $disabled = (bool) $disabled;
@endphp

<button
    type="button"
    title="{{ $label }}"
    aria-label="{{ $label }}"
    aria-pressed="{{ $on ? 'true' : 'false' }}"
    @disabled($disabled)
    {{ $attributes->class([
        'relative inline-flex h-7 w-12 shrink-0 items-center rounded-full border-2 transition',
        'border-[var(--color-erp-accent)] bg-[var(--color-erp-accent)]' => $on && ! $disabled,
        'border-slate-300 bg-slate-200' => ! $on && ! $disabled,
        'cursor-not-allowed border-slate-200 bg-slate-100 opacity-60' => $disabled,
        'hover:opacity-90' => ! $disabled,
    ]) }}
>
    <span
        @class([
            'inline-flex h-5 w-5 items-center justify-center rounded-full bg-white shadow transition-transform',
            'translate-x-5' => $on,
            'translate-x-0.5' => ! $on,
        ])
    >
        @if ($on)
            <svg class="h-3 w-3 text-[var(--color-erp-accent)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
        @else
            <svg class="h-3 w-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
        @endif
    </span>
</button>
