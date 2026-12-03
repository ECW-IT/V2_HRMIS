<div class="p-4">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Current earnings</h1>
            <p class="text-sm text-slate-500">Provisional now earning for employees in the selected pay period. Works while the period is still open. Click an amount to see how it was calculated.</p>
        </div>
        <div class="max-w-xs">
            <label class="mb-1 block text-xs font-medium text-gray-600">Pay period</label>
            <select wire:model.live="payPeriodId" class="w-full rounded border px-2 py-1.5 text-sm">
                @foreach ($periods as $period)
                    <option value="{{ $period->id }}">{{ $period->year }}-{{ str_pad((string) $period->month, 2, '0', STR_PAD_LEFT) }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Emp no</th>
                    <th class="px-3 py-2">Employee name</th>
                    <th class="px-3 py-2 text-right">Now earning</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t" wire:key="earning-{{ $row['employment_id'] }}">
                        <td class="px-3 py-2">{{ $row['employee_no'] }}</td>
                        <td class="px-3 py-2">{{ $row['employee_name'] }}</td>
                        <td class="px-3 py-2 text-right">
                            @if ($row['now_earning'] !== null)
                                <button
                                    type="button"
                                    wire:click="openNowEarning({{ $row['employment_id'] }})"
                                    class="font-medium text-[var(--color-erp-accent)] hover:underline"
                                >{{ $row['now_earning'] }}</button>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-3 py-6 text-center text-slate-500">No employees in this period.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($breakdownEmploymentId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">How now earning is calculated</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $breakdownEmployeeLabel }}</p>

                @if ($nowEarningBreakdown === null)
                    <p class="mt-4 text-sm text-slate-600">Now earning cannot be calculated for this employee (for example, no compensation on the period end date).</p>
                @else
                    <div class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                        <div class="rounded bg-slate-50 px-3 py-2">Gross <span class="font-medium">{{ $nowEarningBreakdown['gross'] }}</span></div>
                        <div class="rounded bg-slate-50 px-3 py-2">Deductions <span class="font-medium">{{ $nowEarningBreakdown['total_deductions'] }}</span></div>
                        <div class="rounded bg-slate-50 px-3 py-2">Net <span class="font-medium">{{ $nowEarningBreakdown['net'] }}</span></div>
                    </div>

                    <h3 class="mt-4 text-sm font-semibold text-slate-700">Attendance details</h3>
                    <div class="mt-2 grid grid-cols-2 gap-2 rounded border bg-white p-3 text-sm sm:grid-cols-5">
                        @foreach ($nowEarningBreakdown['attendance'] as $item)
                            <div class="rounded bg-slate-50 px-2 py-1.5">
                                <div class="text-xs text-slate-500">{{ $item['label'] }}</div>
                                <div class="font-medium text-slate-800">{{ $item['value'] }}</div>
                            </div>
                        @endforeach
                    </div>

                    <h3 class="mt-4 text-sm font-semibold text-slate-700">Pay calculation lines</h3>
                    <div class="relative mt-2 overflow-hidden rounded border bg-white">
                        <table class="min-w-full text-sm">
                            <thead class="erp-thead text-xs uppercase">
                                <tr>
                                    <th class="px-3 py-2 text-left">Name</th>
                                    <th class="px-3 py-2 text-left">Kind</th>
                                    <th class="px-3 py-2 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white">
                                @foreach ($nowEarningBreakdown['lines'] as $payLine)
                                    <tr class="border-t bg-white">
                                        <td class="px-3 py-2">{{ $payLine['name'] }} <span class="text-xs text-slate-400">({{ $payLine['code'] }})</span></td>
                                        <td class="px-3 py-2">{{ $payLine['kind'] }}</td>
                                        <td class="px-3 py-2 text-right font-medium">{{ $payLine['amount'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="mt-4 flex justify-end">
                    <button type="button" wire:click="closeNowEarning" class="rounded border px-3 py-1.5 text-sm">Close</button>
                </div>
            </div>
        </div>
    @endif
</div>
