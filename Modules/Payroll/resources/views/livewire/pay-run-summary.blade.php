@php
    $earningColumns = $report['earning_columns'] ?? [];
    $deductionColumns = $report['deduction_columns'] ?? [];
    $colspan = 4 + count($earningColumns) + 1 + count($deductionColumns) + 2;
@endphp
<div class="p-4">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('payroll.pay-runs.show', $run) }}" class="text-sm text-[var(--color-erp-accent)] underline">Back to pay run</a>
            <h1 class="text-lg font-semibold text-slate-800">{{ $report['title'] }}</h1>
        </div>
        @if ($canExport && $error === null)
            <x-action-icon-button variant="excel" wire:click="downloadExcel" />
        @endif
    </div>

    @if ($error)
        <div class="mb-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ $error }}</div>
    @else
        <div class="summary-scroll rounded bg-white shadow">
            <table class="table-compact min-w-full text-sm">
                <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                    <tr>
                        <th class="summary-freeze-col px-3 py-2">Emp no.</th>
                        <th class="px-3 py-2">Name</th>
                        <th class="px-3 py-2">Department</th>
                        <th class="px-3 py-2">EPF no.</th>
                        @foreach ($earningColumns as $code => $name)
                            <th class="whitespace-nowrap px-3 py-2 text-right">{{ $name }}</th>
                        @endforeach
                        <th class="whitespace-nowrap px-3 py-2 text-right">Gross salary</th>
                        @foreach ($deductionColumns as $code => $name)
                            <th class="whitespace-nowrap px-3 py-2 text-right">{{ $name }}</th>
                        @endforeach
                        <th class="whitespace-nowrap px-3 py-2 text-right">Deductions</th>
                        <th class="whitespace-nowrap px-3 py-2 text-right">Net salary</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['rows'] as $row)
                        <tr class="border-t">
                            <td class="summary-freeze-col px-3 py-2">{{ $row['employee_no'] }}</td>
                            <td class="px-3 py-2">{{ $row['name'] }}</td>
                            <td class="px-3 py-2">{{ $row['department'] }}</td>
                            <td class="px-3 py-2">{{ $row['epf_no'] }}</td>
                            @foreach ($earningColumns as $code => $name)
                                <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($row[$code] ?? '0.00') }}</td>
                            @endforeach
                            <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($row['gross']) }}</td>
                            @foreach ($deductionColumns as $code => $name)
                                <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($row[$code] ?? '0.00') }}</td>
                            @endforeach
                            <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($row['total_deductions']) }}</td>
                            <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($row['net_pay']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $colspan }}" class="px-3 py-6 text-center text-slate-500">No employees.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($report['totals'] !== null && count($report['rows']) > 0)
                    <tfoot>
                        <tr class="border-t bg-slate-50 font-semibold">
                            <td class="summary-freeze-col px-3 py-2" colspan="4">Total</td>
                            @foreach ($earningColumns as $code => $name)
                                <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($report['totals'][$code] ?? '0.00') }}</td>
                            @endforeach
                            <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($report['totals']['gross']) }}</td>
                            @foreach ($deductionColumns as $code => $name)
                                <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($report['totals'][$code] ?? '0.00') }}</td>
                            @endforeach
                            <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($report['totals']['total_deductions']) }}</td>
                            <td class="px-3 py-2 text-right">{{ \App\Support\MoneyDisplay::format($report['totals']['net_pay']) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    @endif
</div>
