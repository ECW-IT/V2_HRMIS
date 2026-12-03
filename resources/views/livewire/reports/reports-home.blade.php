<div class="p-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">Reports</h1>
        <p class="text-sm text-slate-500">Attendance, employee, and payroll report hubs.</p>
    </div>

    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
        @forelse ($cards as $card)
            <a
                href="{{ $card['route'] }}"
                class="rounded border border-slate-200 bg-white p-4 shadow transition hover:border-[var(--color-erp-accent)] hover:bg-[var(--color-erp-accent-soft)]"
            >
                <div class="text-sm font-semibold text-slate-800">{{ $card['title'] }}</div>
                <p class="mt-1 text-xs text-slate-500">{{ $card['description'] }}</p>
            </a>
        @empty
            <p class="rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                No report hubs are available for your permissions.
            </p>
        @endforelse
    </div>
</div>
