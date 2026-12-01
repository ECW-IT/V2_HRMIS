<div class="w-full p-4">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Leave roster</h1>
            <p class="text-sm text-slate-500">Approved leave by section for the month. Holidays are shaded. Download Excel or PDF.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-action-icon-button variant="excel" label="Download Excel" wire:click="downloadExcel" />
            <x-action-icon-button variant="pdf" label="Download PDF" wire:click="downloadPdf" />
        </div>
    </div>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <div class="flex items-center gap-2">
            <button type="button" wire:click="previousMonth" class="rounded border px-2 py-1.5 text-sm" aria-label="Previous month">‹</button>
            <span class="min-w-[8rem] text-center text-sm font-medium text-slate-700">{{ $monthLabel }}</span>
            <button type="button" wire:click="nextMonth" class="rounded border px-2 py-1.5 text-sm" aria-label="Next month">›</button>
            <input type="month" wire:model.live="month" aria-label="Month" class="rounded border px-2 py-1.5 text-sm">
        </div>
        <div class="min-w-[14rem]">
            <label class="mb-1 block text-xs font-medium text-gray-600">Section</label>
            <x-searchable-select
                model="orgUnitId"
                :value="$orgUnitId"
                :options="$sectionOptions"
                empty-label="All sections"
                aria-label="Section filter"
                search-placeholder="Search section"
                input-class="w-full rounded border px-3 py-1.5 text-sm"
            />
        </div>
        <div class="min-w-[14rem]">
            <label class="mb-1 block text-xs font-medium text-gray-600">Employee</label>
            <x-searchable-select
                model="employmentId"
                :value="$employmentId"
                :options="$employeeOptions"
                empty-label="All employees"
                aria-label="Employee filter"
                search-placeholder="Search employee"
                input-class="w-full rounded border px-3 py-1.5 text-sm"
            />
        </div>
    </div>

    @if ($roster['groups'] === [])
        <div class="rounded border bg-white px-4 py-8 text-center text-sm text-slate-500">No employees for this roster.</div>
    @else
        <div class="w-full space-y-6">
            @foreach ($roster['groups'] as $group)
                <div class="w-full overflow-x-auto border border-slate-300 bg-white" wire:key="roster-group-{{ $group['org_unit_id'] ?? $group['name'] }}">
                    <table class="w-full table-fixed border-collapse text-sm text-slate-800" style="min-width: 100%;">
                        <colgroup>
                            <col style="width: 7rem;">
                            <col style="width: 12rem;">
                            @for ($day = 1; $day <= $roster['days_in_month']; $day++)
                                <col>
                            @endfor
                            <col style="width: 5.5rem;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th colspan="{{ 3 + $roster['days_in_month'] }}" class="border border-slate-300 bg-slate-100 px-2 py-1.5 text-left text-sm font-semibold">
                                    {{ $group['name'] }}
                                </th>
                            </tr>
                            <tr class="bg-white">
                                <th class="sticky left-0 z-10 border border-slate-300 bg-white px-2 py-1 text-left font-semibold whitespace-nowrap" style="left: 0;">Emp Code</th>
                                <th class="sticky z-10 border border-slate-300 bg-white px-2 py-1 text-left font-semibold whitespace-nowrap" style="left: 7rem;">Employee</th>
                                @for ($day = 1; $day <= $roster['days_in_month']; $day++)
                                    @php($holidayName = $roster['holidays'][$day] ?? null)
                                    <th
                                        @class([
                                            'border border-slate-300 px-0.5 py-1 text-center font-semibold',
                                            'bg-amber-100' => $holidayName !== null,
                                        ])
                                        @if ($holidayName !== null) title="{{ $holidayName }}" @endif
                                    >{{ $day }}</th>
                                @endfor
                                <th class="border border-slate-300 px-2 py-1 text-right font-semibold whitespace-nowrap">Leave Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['employees'] as $employee)
                                <tr wire:key="roster-emp-{{ $employee['employment_id'] }}">
                                    <td class="sticky z-10 border border-slate-300 bg-white px-2 py-1 whitespace-nowrap" style="left: 0;">{{ $employee['employee_no'] }}</td>
                                    <td class="sticky z-10 border border-slate-300 bg-white px-2 py-1 whitespace-nowrap" style="left: 7rem;">{{ $employee['name'] }}</td>
                                    @for ($day = 1; $day <= $roster['days_in_month']; $day++)
                                        @php($holidayName = $roster['holidays'][$day] ?? null)
                                        <td
                                            @class([
                                                'border border-slate-300 px-0.5 py-1 text-left align-middle whitespace-nowrap',
                                                'bg-amber-50' => $holidayName !== null,
                                            ])
                                            @if ($holidayName !== null) title="{{ $holidayName }}" @endif
                                        >{{ implode(' ', $employee['days'][$day] ?? []) }}</td>
                                    @endfor
                                    <td class="border border-slate-300 px-2 py-1 text-right whitespace-nowrap">{{ $employee['leave_count'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    @endif
</div>
