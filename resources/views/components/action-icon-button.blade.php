@props([
    'variant' => 'edit',
    'label' => null,
    'href' => null,
    'confirm' => true,
])

@php
    $defaultLabels = [
        'add' => 'Add',
        'edit' => 'Edit',
        'view' => 'View',
        'move' => 'Move',
        'deactivate' => 'Deactivate',
        'activate' => 'Activate',
        'delete' => 'Delete',
        'remove' => 'Remove',
        'cancel' => 'Cancel',
        'end' => 'End',
        'permissions' => 'Permissions',
        'approve' => 'Approve all',
        'approve-part' => 'Approve part',
        'refuse' => 'Refuse',
        'reset' => 'Reset',
        'excel' => 'Excel',
        'template' => 'Template',
        'pdf' => 'PDF',
        'close' => 'Close',
        'schedule' => 'Schedule',
        'paid' => 'Paid',
        'break' => 'Break',
        'combine' => 'Combine',
        'gift' => 'Download birthday wish',
    ];

    $label ??= $defaultLabels[$variant] ?? 'Action';

    $colorClass = match ($variant) {
        'add', 'activate', 'approve', 'excel', 'paid' => 'border-green-600 text-green-600',
        'edit', 'view', 'approve-part', 'pdf', 'schedule', 'combine' => 'border-sky-500 text-sky-500',
        'template', 'gift' => 'border-teal-600 text-teal-600',
        'move', 'reset', 'close' => 'border-slate-900 text-slate-900',
        'break' => 'border-amber-600 text-amber-600',
        'permissions' => 'border-[var(--color-erp-accent)] text-[var(--color-erp-accent)]',
        default => 'border-red-600 text-red-600',
    };

    $classes = [
        'inline-flex h-6 w-7 items-center justify-center rounded-md border bg-white/70 shadow-md backdrop-blur-sm hover:bg-white/90',
        $colorClass,
    ];

    $confirmVariants = ['delete', 'deactivate'];
    $existingConfirm = $attributes->get('wire:confirm');
    $needsConfirm = $confirm && (in_array($variant, $confirmVariants, true) || $attributes->has('wire:confirm'));
    $confirmMessage = (is_string($existingConfirm) && trim($existingConfirm) !== '')
        ? $existingConfirm
        : 'Are you sure?';
    $buttonAttributes = $attributes->except(['wire:confirm'])->class($classes);
@endphp

@if ($href)
    <a
        href="{{ $href }}"
        title="{{ $label }}"
        aria-label="{{ $label }}"
        @if ($needsConfirm)
            x-data
            x-on:click.prevent="
                window.showAppConfirm(@js($confirmMessage)).then((yes) => {
                    if (yes) { window.location.href = @js($href); }
                })
            "
        @endif
        {{ $buttonAttributes }}
    >
@else
    <button
        type="button"
        title="{{ $label }}"
        aria-label="{{ $label }}"
        @if ($needsConfirm)
            x-data
            x-init="
                $el.__livewire_confirm = (ok, cancel) => {
                    window.showAppConfirm(@js($confirmMessage)).then((yes) => yes ? ok() : cancel());
                };
            "
        @endif
        {{ $buttonAttributes }}
    >
@endif
    @switch($variant)
        @case('add')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            @break
        @case('edit')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 7.125L16.875 4.5" />
            </svg>
            @break
        @case('view')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            @break
        @case('move')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 3M21 7.5H7.5" />
            </svg>
            @break
        @case('activate')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
            @break
        @case('permissions')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
            </svg>
            @break
        @case('approve')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
            @break
        @case('approve-part')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 7.125L16.875 4.5" />
            </svg>
            @break
        @case('refuse')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            @break
        @case('reset')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
            </svg>
            @break
        @case('excel')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            @break
        @case('template')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m6.75 12H9.75m4.5-3H9.75M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
            </svg>
            @break
        @case('pdf')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
            </svg>
            @break
        @case('close')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            @break
        @case('schedule')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3.75 7.5h16.5M4.5 19.5h15A1.5 1.5 0 0021 18V8.25A1.5 1.5 0 0019.5 6.75h-15A1.5 1.5 0 003 8.25V18a1.5 1.5 0 001.5 1.5z" />
            </svg>
            @break
        @case('paid')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
            @break
        @case('break')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.81a4.5 4.5 0 00-6.36 0L5.25 10.39a4.5 4.5 0 106.36 6.36l.72-.72m-1.52-4.22a4.5 4.5 0 006.36 0l1.58-1.58a4.5 4.5 0 10-6.36-6.36l-.72.72" />
            </svg>
            @break
        @case('combine')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 7.5h9v9h-9v-9zM3.75 3.75h4.5v4.5h-4.5v-4.5zM15.75 15.75h4.5v4.5h-4.5v-4.5z" />
            </svg>
            @break
        @case('gift')
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a1.5 1.5 0 01-1.5 1.5H4.5a1.5 1.5 0 01-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 109.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1114.625 7.5H12m0 0V21m-8.625-9.75h18.75" />
            </svg>
            @break
        @default
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
            </svg>
    @endswitch
@if ($href)
    </a>
@else
    </button>
@endif
