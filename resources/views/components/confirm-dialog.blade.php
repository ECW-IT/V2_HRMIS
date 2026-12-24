{{-- Global Yes / No confirmation used by wire:confirm and action-icon-button --}}
<div
    x-data="appConfirmDialog"
    x-cloak
    x-show="open"
    class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="app-confirm-title"
>
    <div
        class="w-full max-w-sm rounded-lg border border-slate-200 bg-white p-4 shadow-xl"
        @click.stop
    >
        <h3 id="app-confirm-title" class="text-base font-semibold text-slate-800">Confirm</h3>
        <p class="mt-2 text-sm text-slate-600" x-text="message"></p>
        <div class="mt-4 flex justify-end gap-2">
            <button
                type="button"
                class="rounded border border-slate-300 px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                @click="answer(false)"
            >No</button>
            <button
                type="button"
                class="rounded bg-[var(--color-erp-accent)] px-4 py-1.5 text-sm font-medium text-white hover:bg-[var(--color-erp-cyan)]"
                @click="answer(true)"
            >Yes</button>
        </div>
    </div>
</div>
