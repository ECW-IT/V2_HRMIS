<div class="w-full px-4 py-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">Attendance Edit</h1>
        <p class="text-sm text-slate-500">Enter in and out times for one employee, a department month, or a full employee list for one day. You can set the same in and out once and apply them to the whole list. Holiday dates are highlighted.</p>
    </div>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <label class="text-xs text-slate-500">Mode
            <select wire:model.live="mode" class="mt-1 block rounded border px-3 py-1.5 text-sm">
                <option value="employee">Employee</option>
                <option value="department">Department</option>
                <option value="day">Day</option>
            </select>
        </label>
        @if ($mode === 'day')
            <label class="text-xs text-slate-500">Date
                <input type="date" wire:model="date" class="mt-1 block rounded border px-3 py-1.5 text-sm">
            </label>
            <label class="text-xs text-slate-500">Department
                <select wire:model="departmentId" class="mt-1 block rounded border px-3 py-1.5 text-sm">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                </select>
            </label>
            <button type="button" wire:click="loadMonth" class="rounded border px-3 py-1.5 text-sm">Show day</button>
        @else
            <label class="text-xs text-slate-500">Month
                <input type="month" wire:model="month" class="mt-1 block rounded border px-3 py-1.5 text-sm">
            </label>
            @if ($mode === 'employee')
                <label class="text-xs text-slate-500">Employee number
                    <div class="mt-1 w-72">
                        <x-searchable-select
                            model="employeeNo"
                            :value="$employeeNo"
                            :options="$employeeOptions"
                            empty-label="Select"
                            aria-label="Employee number"
                            search-placeholder="Search number or calling name"
                            input-class="w-full rounded border px-3 py-1.5 text-sm"
                        />
                    </div>
                </label>
            @else
                <label class="text-xs text-slate-500">Department
                    <select wire:model="departmentId" class="mt-1 block rounded border px-3 py-1.5 text-sm">
                        <option value="">Select</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <button type="button" wire:click="loadMonth" class="rounded border px-3 py-1.5 text-sm">Show month</button>
        @endif
        @if ($canAdjust && $loaded && ! $locked)
            <button type="button" wire:click="saveMonth" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">Save</button>
        @endif
    </div>

    @if ($notice !== '')
        <p @class([
            'mb-4 rounded border px-3 py-2 text-sm',
            'border-emerald-200 bg-emerald-50 text-emerald-800' => $noticeTone === 'success',
            'border-red-200 bg-red-50 text-red-700' => $noticeTone === 'error',
            'border-slate-200 bg-slate-50 text-slate-700' => $noticeTone === 'info',
        ])>{{ $notice }}</p>
    @endif

    @if ($loaded && $canAdjust && ! $locked)
        <div class="mb-3 flex flex-wrap items-end gap-3 rounded border bg-white px-3 py-3">
            <p class="w-full text-xs text-slate-500">
                @if ($mode === 'day')
                    Set the same in and out once for every employee below, then apply to save.
                @elseif ($mode === 'employee')
                    Set the same in and out once for every day in this month, then apply to save.
                @else
                    Set the same in and out once for every employee and day below, then apply to save.
                @endif
            </p>
            <label class="text-xs text-slate-500">Same in
                <input type="time" step="1" wire:model="bulkIn" class="mt-1 block rounded border px-2 py-1 text-sm">
            </label>
            <label class="text-xs text-slate-500">Same out
                <input type="time" step="1" wire:model="bulkOut" class="mt-1 block rounded border px-2 py-1 text-sm">
            </label>
            <button type="button" wire:click="applySameTimes" wire:loading.attr="disabled" class="rounded border px-3 py-1.5 text-sm">Apply and save</button>
        </div>
    @endif

    @if ($mode === 'day' && $loaded)
        @if ($dayHoliday !== '')
            <p class="mb-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">Holiday: {{ $dayHoliday }}</p>
        @endif
        <div class="overflow-hidden rounded border bg-white">
            <table class="table-compact min-w-full w-full text-left">
                <thead class="erp-thead text-xs uppercase">
                    <tr>
                        <th class="px-3 py-2">Emp Code</th>
                        <th class="px-3 py-2">Employee</th>
                        <th class="px-3 py-2">In</th>
                        <th class="px-3 py-2">Out</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $index => $row)
                        @php($day = $row['days'][0] ?? null)
                        <tr class="border-t {{ $dayHoliday !== '' ? 'bg-amber-50' : '' }}" wire:key="day-emp-{{ $row['employment_id'] }}">
                            <td class="px-3 py-2">{{ $row['employee_no'] }}</td>
                            <td class="px-3 py-2">
                                {{ $row['name'] }}
                                @if ($row['enrolment_missing'])
                                    <span class="mt-1 block text-xs text-amber-700">No fingerprint enrolment, so times cannot be saved.</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                @if ($day !== null)
                                    <input type="time" step="1" wire:model="rows.{{ $index }}.days.0.in" class="rounded border px-2 py-1 text-sm" @disabled($locked || ! $canAdjust || $row['enrolment_missing'])>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                @if ($day !== null)
                                    <input type="time" step="1" wire:model="rows.{{ $index }}.days.0.out" class="rounded border px-2 py-1 text-sm" @disabled($locked || ! $canAdjust || $row['enrolment_missing'])>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif ($mode !== 'day')
        @foreach ($rows as $index => $row)
            <section class="mb-8" wire:key="emp-{{ $row['employment_id'] }}">
                <h2 class="mb-2 text-sm font-semibold text-slate-800">{{ $row['employee_no'] }} · {{ $row['name'] }}</h2>
                @if ($row['enrolment_missing'])
                    <p class="mb-2 text-xs text-amber-700">No fingerprint enrolment, so times for this employee cannot be saved.</p>
                @endif
                <div class="overflow-hidden rounded border bg-white">
                    <table class="table-compact min-w-full text-left">
                        <thead class="erp-thead text-xs uppercase">
                            <tr>
                                <th class="px-3 py-2">Date</th>
                                <th class="px-3 py-2">In</th>
                                <th class="px-3 py-2">Out</th>
                                <th class="px-3 py-2">Holiday</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($row['days'] as $dayIndex => $day)
                                <tr class="border-t {{ $day['holiday'] !== '' ? 'bg-amber-50' : '' }}" wire:key="day-{{ $row['employment_id'] }}-{{ $day['date'] }}">
                                    <td class="px-3 py-2">{{ $day['date'] }}</td>
                                    <td class="px-3 py-2">
                                        <input type="time" step="1" wire:model="rows.{{ $index }}.days.{{ $dayIndex }}.in" class="rounded border px-2 py-1 text-sm" @disabled($locked || ! $canAdjust)>
                                    </td>
                                    <td class="px-3 py-2">
                                        <input type="time" step="1" wire:model="rows.{{ $index }}.days.{{ $dayIndex }}.out" class="rounded border px-2 py-1 text-sm" @disabled($locked || ! $canAdjust)>
                                    </td>
                                    <td class="px-3 py-2 text-amber-800">{{ $day['holiday'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    @endif
</div>
