<div class="p-4">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">How calculated</h1>
            <p class="text-sm text-slate-500">Shared payroll formulas for all employees. Category sections show where extra-day rules differ.</p>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">As of</label>
            <input type="date" wire:model.live="asOf" class="rounded border px-3 py-1.5 text-sm">
        </div>
    </div>

    @if ($missing !== [])
        <div class="mb-4 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            {{ implode(' ', $missing) }} Examples use placeholder figures until rates and settings are complete.
        </div>
    @endif

    <div class="mb-4 overflow-hidden rounded border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-sky-200 bg-sky-100 px-4 py-2 text-sm font-semibold uppercase tracking-wide text-sky-900">
            How calculated
        </div>
        <div class="divide-y divide-slate-200">
            @forelse ($common as $line)
                <div class="px-4 py-2.5 text-sm text-slate-700">{{ $line }}</div>
            @empty
                <div class="px-4 py-6 text-center text-sm text-slate-500">No common formulas available.</div>
            @endforelse
        </div>
        <div class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500">
            Example uses basic {{ '45000.00' }}, credited days {{ '24.00' }}, expected days {{ '25.0' }} as of {{ $asOfDisplay }}.
        </div>
    </div>

    @foreach ($categories as $category)
        <div class="mb-4 overflow-hidden rounded border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-sky-200 bg-sky-100 px-4 py-2 text-sm font-semibold uppercase tracking-wide text-sky-900">
                {{ $category['code'] }} — {{ $category['name'] }}
                <span class="ml-2 font-normal normal-case text-sky-800">(extra day: {{ $category['method'] }})</span>
            </div>
            <div class="divide-y divide-slate-200">
                @foreach ($category['lines'] as $line)
                    <div class="px-4 py-2.5 text-sm text-slate-700">{{ $line }}</div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
