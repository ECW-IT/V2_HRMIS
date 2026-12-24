<div class="p-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">Reports</h1>
    </div>

    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
        @forelse ($cards as $card)
            <a
                href="{{ $card['route'] }}"
                class="flex items-center gap-3 rounded border border-slate-200 bg-white p-4 shadow transition hover:border-[var(--color-erp-accent)] hover:bg-[var(--color-erp-accent-soft)]"
            >
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded border border-[var(--color-erp-accent)]/30 bg-[var(--color-erp-accent-soft)] text-xl">
                    {{ $card['icon'] }}
                </div>
                <div class="text-sm font-semibold text-slate-800">{{ $card['title'] }}</div>
            </a>
        @empty
            <p class="rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                No report hubs are available for your permissions.
            </p>
        @endforelse
    </div>
</div>
