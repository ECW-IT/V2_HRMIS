<div class="relative w-full space-y-4 px-4 py-4">
    <div
        wire:loading.flex
        wire:target="export,downloadReport,downloadAttendanceReport,downloadIncompleteReport,completeDate,confirmCompleteDate"
        class="fixed inset-0 z-50 items-center justify-center bg-slate-900/40"
        role="status"
        aria-live="polite"
    >
        <div class="mx-4 flex items-center gap-3 rounded-lg bg-white px-5 py-4 shadow-lg">
            <span class="inline-block h-5 w-5 animate-spin rounded-full border-2 border-blue-600 border-t-transparent" aria-hidden="true"></span>
            <div>
                <div class="text-sm font-medium text-slate-800">Processing…</div>
                <div class="text-xs text-slate-500">Please wait.</div>
            </div>
        </div>
    </div>

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-gray-800">Attendance Records</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span
                wire:loading.inline-flex
                wire:target="export,downloadReport,downloadAttendanceReport,downloadIncompleteReport,completeDate,confirmCompleteDate"
                class="items-center gap-1.5 text-xs text-blue-700"
            >
                <span class="inline-block h-3.5 w-3.5 animate-spin rounded-full border-2 border-blue-600 border-t-transparent" aria-hidden="true"></span>
                Processing…
            </span>
            <button type="button" wire:click="export" wire:loading.attr="disabled" wire:target="export,downloadReport,downloadAttendanceReport,downloadIncompleteReport,completeDate,confirmCompleteDate" title="Export" class="inline-flex items-center gap-1.5 rounded border border-blue-600 px-3 py-1 text-xs font-medium text-blue-600 hover:bg-blue-50 disabled:cursor-wait disabled:opacity-60">
                <i class="bi bi-file-earmark-excel" aria-hidden="true"></i>
            </button>
            <button type="button" wire:click="downloadReport" wire:loading.attr="disabled" wire:target="export,downloadReport,downloadAttendanceReport,downloadIncompleteReport,completeDate,confirmCompleteDate" title="Absent report" class="inline-flex items-center gap-1.5 rounded border border-blue-600 px-3 py-1 text-xs font-medium text-blue-600 hover:bg-blue-50 disabled:cursor-wait disabled:opacity-60">
                <i class="bi bi-person-x" aria-hidden="true"></i>
            </button>
            <button type="button" wire:click="downloadAttendanceReport" wire:loading.attr="disabled" wire:target="export,downloadReport,downloadAttendanceReport,downloadIncompleteReport,completeDate,confirmCompleteDate" title="Attendance report" class="inline-flex items-center gap-1.5 rounded border border-blue-600 px-3 py-1 text-xs font-medium text-blue-600 hover:bg-blue-50 disabled:cursor-wait disabled:opacity-60">
                <i class="bi bi-person-check" aria-hidden="true"></i>
            </button>
            <button type="button" wire:click="downloadIncompleteReport" wire:loading.attr="disabled" wire:target="export,downloadReport,downloadAttendanceReport,downloadIncompleteReport,completeDate,confirmCompleteDate" title="Incomplete report" class="inline-flex items-center gap-1.5 rounded border border-blue-600 px-3 py-1 text-xs font-medium text-blue-600 hover:bg-blue-50 disabled:cursor-wait disabled:opacity-60">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            </button>
            @if ($canSelect)
                <button
                    type="button"
                    wire:click="completeDate"
                    wire:loading.attr="disabled"
                    wire:target="export,downloadReport,downloadAttendanceReport,downloadIncompleteReport,completeDate,confirmCompleteDate"
                    @disabled(! $canComplete)
                    title="{{ $completeHint !== '' ? $completeHint : 'Approve late and OT for selected rows' }}"
                    class="inline-flex items-center gap-1.5 rounded bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Approval date
                </button>
            @endif
        </div>
    </div>

    @if ($notice !== '')
        <p class="rounded bg-green-100 px-4 py-2 text-sm text-green-700">{{ $notice }}</p>
    @endif
    @if ($error !== '')
        <p class="rounded bg-red-100 px-4 py-2 text-sm text-red-700">{{ $error }}</p>
    @endif
    @if ($completeHint !== '' && $canComplete === false)
        <p class="text-xs text-amber-700">{{ $completeHint }}</p>
    @endif

    <div class="flex flex-wrap items-end gap-3">
        <label class="text-xs text-gray-600">Date from
            <input type="date" wire:model="from" class="mt-1 block rounded border px-3 py-1 text-sm" />
        </label>
        <label class="text-xs text-gray-600">Date to
            <input type="date" wire:model="to" class="mt-1 block rounded border px-3 py-1 text-sm" />
        </label>
        <label class="text-xs text-gray-600">Employee
            <div class="mt-1 w-72">
                <x-searchable-select
                    model="employeeNo"
                    :value="$employeeNo"
                    :options="$employeeOptions"
                    empty-label="All"
                    aria-label="Employee number or name"
                    search-placeholder="Search employee number or calling name"
                    input-class="w-full rounded border px-3 py-1 text-sm"
                />
            </div>
        </label>
        <label class="text-xs text-gray-600">Department
            <select wire:model="orgUnitId" class="mt-1 block rounded border px-3 py-1 text-sm">
                <option value="">All</option>
                <x-org-unit-options :units="$units" />
            </select>
        </label>
        <label class="text-xs text-gray-600">Shift
            <select wire:model="shiftId" class="mt-1 block rounded border px-3 py-1 text-sm">
                <option value="">All</option>
                @foreach($shifts as $shift)
                    <option value="{{ $shift->id }}">{{ $shift->code }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs text-gray-600">Status
            <select wire:model="status" class="mt-1 block rounded border px-3 py-1 text-sm">
                <option value="">All</option>
                @foreach($statuses as $item)
                    <option value="{{ $item }}">{{ $item }}</option>
                @endforeach
            </select>
        </label>
        <button
            type="button"
            wire:click="applyFilters"
            wire:loading.attr="disabled"
            wire:target="applyFilters"
            class="inline-flex items-center gap-1.5 rounded bg-blue-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-blue-700 disabled:cursor-wait disabled:opacity-60"
        >
            <span wire:loading.remove wire:target="applyFilters">Filter</span>
            <span wire:loading wire:target="applyFilters" class="inline-flex items-center gap-1.5">
                <span class="inline-block h-3.5 w-3.5 animate-spin rounded-full border-2 border-white border-t-transparent" aria-hidden="true"></span>
                Filtering…
            </span>
        </button>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
        @foreach($cards as $label => $count)
            <div @class([
                'rounded px-4 py-3 shadow',
                'border border-green-200 bg-green-50' => $label === 'Today attendance',
                'border border-slate-200 bg-slate-50' => $label === 'Included employees',
                'border border-red-200 bg-red-50' => $label === 'Absent',
                'border border-blue-200 bg-blue-50' => $label === 'On leave',
                'border border-amber-200 bg-amber-50' => $label === 'Incomplete',
                'bg-white' => ! in_array($label, ['Today attendance', 'Included employees', 'Absent', 'On leave', 'Incomplete'], true),
            ])>
                <div @class([
                    'text-xs',
                    'text-green-700' => $label === 'Today attendance',
                    'text-slate-600' => $label === 'Included employees',
                    'text-red-700' => $label === 'Absent',
                    'text-blue-700' => $label === 'On leave',
                    'text-amber-700' => $label === 'Incomplete',
                    'text-gray-500' => ! in_array($label, ['Today attendance', 'Included employees', 'Absent', 'On leave', 'Incomplete'], true),
                ])>{{ $label }}</div>
                <div @class([
                    'text-xl font-semibold',
                    'text-green-800' => $label === 'Today attendance',
                    'text-slate-800' => $label === 'Included employees',
                    'text-red-800' => $label === 'Absent',
                    'text-blue-800' => $label === 'On leave',
                    'text-amber-800' => $label === 'Incomplete',
                    'text-gray-800' => ! in_array($label, ['Today attendance', 'Included employees', 'Absent', 'On leave', 'Incomplete'], true),
                ])>{{ $count }}</div>
            </div>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded bg-white shadow">
        <table class="w-full table-compact text-sm">
            <thead class="erp-thead border-b">
                <tr>
                    @if ($canSelect)
                        <th class="px-3 py-2">
                            <input type="checkbox" aria-label="Select all" wire:click="toggleAll" @checked($allSelected) @disabled($rows === []) />
                        </th>
                    @endif
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Date</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Employee no.</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Calling name</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Org unit</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Shift</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Status</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Day value</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">First in</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Last out</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Super OT first</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Super OT last</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600">Late total</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600">OT total</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600">Super OT</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600"></th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($rows as $row)
                    <tr
                        wire:key="board-{{ $row['id'] }}-{{ $row['date'] }}"
                        @class([
                            'bg-red-50 hover:bg-red-100' => ($row['base_status'] ?? '') === 'Absent',
                            'bg-blue-50 hover:bg-blue-100' => ($row['base_status'] ?? '') === 'On leave',
                            'bg-amber-50 hover:bg-amber-100' => ($row['base_status'] ?? '') === 'Incomplete' || ! empty($row['is_incomplete']),
                            'bg-emerald-50 hover:bg-emerald-100' => ! in_array($row['base_status'] ?? '', ['Absent', 'On leave', 'Incomplete'], true)
                                && empty($row['is_incomplete'])
                                && ($row['approval_state'] ?? '') === 'approved',
                            'bg-orange-50 hover:bg-orange-100' => ! in_array($row['base_status'] ?? '', ['Absent', 'On leave', 'Incomplete'], true)
                                && empty($row['is_incomplete'])
                                && ($row['approval_state'] ?? '') === 'pending',
                            'hover:bg-gray-50' => ! in_array($row['base_status'] ?? '', ['Absent', 'On leave', 'Incomplete'], true)
                                && empty($row['is_incomplete'])
                                && ($row['approval_state'] ?? '') === '',
                        ])
                    >
                        @if ($canSelect)
                            <td class="px-3 py-1.5">
                                <input type="checkbox" wire:model.live="selected" value="{{ $row['id'] }}|{{ $row['date'] }}" />
                            </td>
                        @endif
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $row['date'], config('app.timezone'))->format('l, Y-m-d') }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['employee_no'] }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['name'] }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['org_unit'] }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['shift'] }}</td>
                        <td class="px-3 py-1.5 text-xs">
                            <span @class([
                                'inline-flex rounded px-2 py-0.5 font-medium',
                                'bg-red-100 text-red-800' => ($row['base_status'] ?? '') === 'Absent',
                                'bg-blue-100 text-blue-800' => ($row['base_status'] ?? '') === 'On leave',
                                'bg-amber-100 text-amber-800' => ($row['base_status'] ?? '') === 'Incomplete' || ! empty($row['is_incomplete']),
                                'text-gray-700' => ! in_array($row['base_status'] ?? '', ['Absent', 'On leave', 'Incomplete'], true) && empty($row['is_incomplete']),
                            ])>{{ $row['status'] }}</span>
                        </td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['day_value'] }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['first_in'] }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['last_out'] }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['super_ot_first'] ?? '' }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['super_ot_last'] ?? '' }}</td>
                        <td class="px-3 py-1.5 text-right text-xs text-gray-700">{{ $row['late_total'] ?? '' }}</td>
                        <td class="px-3 py-1.5 text-right text-xs text-gray-700">{{ $row['ot_total'] ?? '' }}</td>
                        <td class="px-3 py-1.5 text-right text-xs text-gray-700">{{ $row['super_ot'] ?? '' }}</td>
                        <td class="px-3 py-1.5 text-right text-xs">
                            <a
                                href="{{ route('attendance.timecards.show', $row['id']) }}?month={{ $row['month'] }}"
                                class="font-medium text-blue-700 hover:underline"
                            >View</a>
                            @if (! empty($row['is_incomplete']))
                                <a
                                    href="{{ route('attendance.timecards.show', $row['id']) }}?month={{ $row['month'] }}"
                                    class="ml-2 font-medium text-blue-700 hover:underline"
                                    onclick="event.stopPropagation()"
                                >Edit</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canSelect ? 16 : 15 }}" class="px-3 py-6 text-center text-sm text-gray-500">No employees for this date range.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showIncompleteModal)
        <div
            class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="incomplete-approval-title"
            wire:click.self="cancelCompleteDate"
        >
            <div class="popup w-full max-w-md bg-white p-4 shadow-xl">
                <h2 id="incomplete-approval-title" class="text-base font-semibold text-gray-800">Incomplete attendance</h2>
                <p class="mt-2 text-sm text-gray-700">This attendance is incomplete. First edit this attendance time.</p>
                <p class="mt-3 text-xs font-semibold text-gray-600">Employee no.</p>
                <ul class="mt-1 max-h-48 list-disc overflow-y-auto pl-5 text-sm text-gray-800">
                    @foreach ($incompleteEmployeeNos as $employeeNo)
                        <li wire:key="incomplete-emp-{{ $employeeNo }}">{{ $employeeNo }}</li>
                    @endforeach
                </ul>
                <p class="mt-3 text-sm text-gray-700">If you do not edit it, approve the date?</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button
                        type="button"
                        wire:click="cancelCompleteDate"
                        class="rounded border border-slate-300 px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >No</button>
                    <button
                        type="button"
                        wire:click="confirmCompleteDate"
                        wire:loading.attr="disabled"
                        wire:target="confirmCompleteDate"
                        class="rounded bg-emerald-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:cursor-wait disabled:opacity-60"
                    >Yes</button>
                </div>
            </div>
        </div>
    @endif
</div>
