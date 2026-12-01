<div class="p-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">Attendance reports</h1>
        <p class="text-sm text-slate-500">Present, absent, invalid, OT, individual summary, and corrections.</p>
    </div>

    @if ($error)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
    @endif

    <div class="mb-4 grid grid-cols-1 gap-3 rounded bg-white p-4 shadow md:grid-cols-3">
        <div class="md:col-span-3">
            <label class="mb-1 block text-xs font-medium text-gray-600">Report</label>
            <select wire:model.live="reportType" class="w-full rounded border px-3 py-1.5 text-sm">
                @foreach ($reportTypes as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        @if ($reportType !== 'summary')
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Date mode</label>
                <select wire:model.live="dateMode" class="w-full rounded border px-3 py-1.5 text-sm">
                    <option value="daily">Daily</option>
                    <option value="range">Selected range</option>
                </select>
            </div>
        @endif

        @if ($reportType === 'summary' || $dateMode === 'range')
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">From</label>
                <input type="date" wire:model="dateFrom" class="w-full rounded border px-3 py-1.5 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">To</label>
                <input type="date" wire:model="dateTo" class="w-full rounded border px-3 py-1.5 text-sm">
            </div>
        @else
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Date</label>
                <input type="date" wire:model="date" class="w-full rounded border px-3 py-1.5 text-sm">
            </div>
        @endif

        @if (in_array($reportType, ['present', 'absent', 'invalid', 'ot', 'correction'], true))
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Org unit</label>
                <select wire:model="orgUnitId" class="w-full rounded border px-3 py-1.5 text-sm">
                    <option value="">All</option>
                    <x-org-unit-options :units="$units" />
                </select>
            </div>
        @endif

        @if (in_array($reportType, ['present', 'absent', 'invalid'], true))
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Shift</label>
                <select wire:model="shiftId" class="w-full rounded border px-3 py-1.5 text-sm">
                    <option value="">All</option>
                    @foreach ($shifts as $shift)
                        <option value="{{ $shift->id }}">{{ $shift->code }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if (in_array($reportType, ['ot', 'summary', 'correction'], true))
            <div class="md:col-span-2">
                <label class="mb-1 block text-xs font-medium text-gray-600">
                    Employee @if ($reportType === 'summary') (required) @endif
                </label>
                <select wire:model="employmentId" class="w-full rounded border px-3 py-1.5 text-sm">
                    <option value="">{{ $reportType === 'summary' ? '— Select —' : 'All' }}</option>
                    @foreach ($employees as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="flex flex-wrap items-end gap-2 md:col-span-3">
            <button type="button" wire:click="runReport" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Run</button>
            <button type="button" wire:click="downloadExcel" class="rounded border px-3 py-1.5 text-sm">Download Excel</button>
            @if ($canPdf)
                <button type="button" wire:click="downloadPdf" class="rounded border px-3 py-1.5 text-sm">Download PDF</button>
            @endif
        </div>
    </div>

    @if ($reportTitle !== '')
        <div class="overflow-x-auto rounded bg-white shadow">
            <div class="border-b px-3 py-2 text-sm font-medium text-slate-700">{{ $reportTitle }} ({{ count($rows) }})</div>
            <table class="table-compact min-w-full text-left text-sm">
                <thead class="erp-thead text-xs uppercase">
                    <tr>
                        @foreach ($headings as $heading)
                            <th class="px-3 py-2">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr @class([
                            'border-t hover:bg-[var(--color-erp-row-hover)]',
                            'bg-amber-50' => isset($row[5]) && $row[5] === 'Too little presence',
                        ])>
                            @foreach ($row as $cell)
                                <td class="px-3 py-2">{{ $cell ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ max(count($headings), 1) }}" class="px-3 py-6 text-center text-slate-500">No rows.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if ($reportType === 'correction')
                <p class="border-t px-3 py-2 text-xs text-slate-500">Shows adjustments, OT/late decisions, and summary overrides. Direct punch edits without an adjustment are not listed.</p>
            @endif
        </div>
    @endif
</div>
