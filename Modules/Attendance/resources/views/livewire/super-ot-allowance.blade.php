<div class="w-full px-4 py-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">Super OT allowance</h1>
        <p class="mt-1 text-xs text-slate-500">Super OT is calculated only while this company allowance is active and the work date is inside the effective dates.</p>
    </div>

    @if ($notice !== '')
        <p @class([
            'mb-4 rounded border px-3 py-2 text-sm',
            'border-emerald-200 bg-emerald-50 text-emerald-800' => $noticeTone === 'success',
            'border-red-200 bg-red-50 text-red-700' => $noticeTone === 'error',
            'border-slate-200 bg-slate-50 text-slate-700' => $noticeTone === 'info',
        ])>{{ $notice }}</p>
    @endif

    <div class="max-w-lg rounded border bg-white p-4">
        <label class="mb-4 flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" wire:model="is_active" @disabled(! $canAdjust)>
            Super OT active
        </label>
        <label class="mb-3 block text-xs text-slate-500">Effective from
            <input type="date" wire:model="effective_from" class="mt-1 block w-full rounded border px-3 py-1.5 text-sm" @disabled(! $canAdjust)>
        </label>
        <label class="mb-4 block text-xs text-slate-500">Effective to
            <input type="date" wire:model="effective_to" class="mt-1 block w-full rounded border px-3 py-1.5 text-sm" @disabled(! $canAdjust)>
        </label>
        @if ($canAdjust)
            <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">Save</button>
        @endif
    </div>
</div>
