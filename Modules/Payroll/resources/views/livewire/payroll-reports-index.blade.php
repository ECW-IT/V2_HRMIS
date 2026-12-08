<div class="p-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">Payroll reports</h1>
        <p class="text-sm text-slate-500">Pay-run reports from calculated payroll details.</p>
    </div>

    @if ($error)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
    @endif

    <div class="mb-4 grid grid-cols-1 gap-3 rounded bg-white p-4 shadow md:grid-cols-2">
        <div class="md:col-span-2">
            <label class="mb-1 block text-xs font-medium text-gray-600">Report type</label>
            <select wire:model.live="reportType" class="w-full rounded border px-3 py-1.5 text-sm">
                @foreach ($reportTypes as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        @if ($reportType === 'employee_payroll')
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">From month</label>
                <input type="month" wire:model.live="monthFrom" class="w-full rounded border px-3 py-1.5 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">To month</label>
                <input type="month" wire:model.live="monthTo" class="w-full rounded border px-3 py-1.5 text-sm">
            </div>
            <div class="md:col-span-2">
                <label class="mb-1 block text-xs font-medium text-gray-600">Employee</label>
                <x-searchable-select
                    model="employmentId"
                    :value="$employmentId"
                    :options="$employees"
                    empty-label="All employees"
                    aria-label="Employee"
                    search-placeholder="Search employee"
                />
            </div>
        @else
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Pay run</label>
                <select wire:model.live="payRunId" class="w-full rounded border px-3 py-1.5 text-sm">
                    <option value="">— Select —</option>
                    @foreach ($payRuns as $run)
                        <option value="{{ $run->id }}">
                            {{ sprintf('%04d-%02d', $run->payPeriod->year, $run->payPeriod->month) }}
                            ({{ $run->status->value }})
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        @if (in_array($reportType, ['allowance', 'deduction'], true))
            <div class="md:col-span-2">
                <label class="mb-1 block text-xs font-medium text-gray-600">
                    {{ $reportType === 'allowance' ? 'Allowance type' : 'Deduction type' }}
                </label>
                <x-searchable-select
                    model="componentCode"
                    :value="$componentCode"
                    :options="$components"
                    empty-label="— Select —"
                    :aria-label="$reportType === 'allowance' ? 'Allowance type' : 'Deduction type'"
                    search-placeholder="Search type"
                />
            </div>
        @endif

        @if ($reportType !== 'payslips')
            <div class="flex flex-wrap items-end gap-2 md:col-span-2">
                <button type="button" wire:click="runReport" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Run</button>
                @if ($canExport)
                    <button type="button" wire:click="downloadExcel" class="rounded border px-3 py-1.5 text-sm">Download Excel</button>
                    @if ($reportType === 'epf_etf')
                        <button type="button" wire:click="downloadEtf" class="rounded border px-3 py-1.5 text-sm">Download ETF Excel</button>
                    @endif
                @endif
            </div>
        @endif
    </div>

    @if ($reportType === 'employee_payroll' && $employeeDetails)
        @php
            $detailLabels = [
                'employee_no' => 'Employee no.',
                'name' => 'Name',
                'designation' => 'Designation',
                'org_unit' => 'Org unit',
                'epf_no' => 'EPF no.',
                'hire_date' => 'Hire date',
                'appointment_date' => 'Date of appointment',
                'basic_salary' => 'Basic salary',
                'payment' => 'Payment',
                'months_shown' => 'Months shown',
            ];
        @endphp
        <div class="mb-4 grid grid-cols-2 gap-2 rounded border border-slate-200 bg-white p-4 shadow sm:grid-cols-4">
            @foreach ($detailLabels as $key => $label)
                <div>
                    <div class="text-[11px] uppercase tracking-wide text-slate-500">{{ $label }}</div>
                    <div class="text-sm font-medium text-slate-800">{{ $employeeDetails[$key] ?? '—' }}</div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($reportType === 'payslips')
        <div class="overflow-x-auto rounded bg-white shadow">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-2">
                <div class="text-sm font-medium text-slate-700">Pay slips</div>
                @if ($canExport && $payslipEmployees->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" wire:click="selectAllPayslips" class="rounded border px-2 py-1 text-xs">Select all</button>
                        <button type="button" wire:click="clearPayslipSelection" class="rounded border px-2 py-1 text-xs">Clear</button>
                        <a
                            href="{{ route('payroll.payslips.batch', ['run' => $payRunId, 'ids' => $selectedPayslipIds]) }}"
                            @class([
                                'rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-xs font-medium text-white',
                                'pointer-events-none opacity-40' => $selectedPayslipIds === [],
                            ])
                        >
                            Download selected ({{ count($selectedPayslipIds) }})
                        </a>
                    </div>
                @endif
            </div>
            <table class="table-compact min-w-full text-left text-sm">
                <thead class="erp-thead text-xs uppercase">
                    <tr>
                        @if ($canExport)
                            <th class="px-3 py-2 w-10"></th>
                        @endif
                        <th class="px-3 py-2">Employee no.</th>
                        <th class="px-3 py-2">Name</th>
                        <th class="px-3 py-2">Net</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payslipEmployees as $employee)
                        <tr class="border-t hover:bg-[var(--color-erp-row-hover)]" wire:key="payslip-{{ $employee->id }}">
                            @if ($canExport)
                                <td class="px-3 py-2">
                                    <input type="checkbox" wire:model.live="selectedPayslipIds" value="{{ $employee->id }}" />
                                </td>
                            @endif
                            <td class="px-3 py-2">{{ $employee->employee_no }}</td>
                            <td class="px-3 py-2">{{ $employee->name }}</td>
                            <td class="px-3 py-2">{{ number_format((float) $employee->net_pay, 2) }}</td>
                            <td class="px-3 py-2 text-right space-x-3 whitespace-nowrap">
                                <a
                                    href="{{ route('payroll.payslips.show', [$payRunId, $employee->id, 'view' => 1]) }}"
                                    target="_blank"
                                    class="text-sm text-[var(--color-erp-accent)] hover:underline"
                                >
                                    View payslip
                                </a>
                                @if ($canExport)
                                    <a
                                        href="{{ route('payroll.payslips.show', [$payRunId, $employee->id]) }}"
                                        class="text-sm text-slate-600 hover:underline"
                                    >
                                        Download
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canExport ? 5 : 4 }}" class="px-3 py-6 text-center text-slate-500">Select an approved pay run to list payslips.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @elseif ($reportTitle !== '')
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
                        <tr class="border-t hover:bg-[var(--color-erp-row-hover)]">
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
        </div>
    @endif
</div>
