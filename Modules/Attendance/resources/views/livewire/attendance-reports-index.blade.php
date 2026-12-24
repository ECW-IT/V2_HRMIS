<div class="p-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">Attendance reports</h1>
    </div>

    @if ($error)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
    @endif

    <div class="mb-4 grid grid-cols-1 gap-3 rounded bg-white p-4 shadow md:grid-cols-4">
        <div class="md:col-span-4">
            <label class="mb-1 block text-xs font-medium text-gray-600">Report</label>
            <select wire:model.live="reportType" class="w-full rounded border px-3 py-1.5 text-sm">
                @foreach ($reportTypes as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">From <span class="text-red-500">*</span></label>
            <input type="date" wire:model.live="dateFrom" class="w-full rounded border px-3 py-1.5 text-sm">
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">To <span class="text-red-500">*</span></label>
            <input type="date" wire:model.live="dateTo" class="w-full rounded border px-3 py-1.5 text-sm">
        </div>

        <x-report-employee-filters
            :departments="$departments"
            :department-id="$departmentId"
            :employee-options="$employeeOptions"
            :employment-id="$employmentId"
            :employee-empty-label="$reportType === 'summary' ? '— Select —' : 'All'"
            :employee-required="$reportType === 'summary'"
            :show-calling-name="false"
            search-placeholder="Search employee no or calling name"
        />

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

        <div class="flex flex-wrap items-end gap-2 md:col-span-4">
            <button type="button" wire:click="runReport" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Run</button>
            <button type="button" wire:click="downloadExcel" class="rounded border px-3 py-1.5 text-sm">Download Excel</button>
            @if ($canPdf)
                <button type="button" wire:click="downloadPdf" class="rounded border px-3 py-1.5 text-sm">Download PDF</button>
            @endif
        </div>
    </div>

    @if ($reportTitle !== '')
        <x-report-table-scroll>
            <div class="border-b px-3 py-2 text-sm font-medium text-slate-700">{{ $reportTitle }} ({{ count($rows) }})</div>
            <table class="table-compact min-w-full text-left text-sm">
                <thead class="erp-thead sticky top-0 z-10 text-xs uppercase">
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
                            'bg-amber-50' => isset($row[5]) && $row[5] === 'Incomplete',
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
        </x-report-table-scroll>
    @endif
</div>
