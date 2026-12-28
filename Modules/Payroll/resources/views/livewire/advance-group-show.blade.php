<div class="p-4">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('payroll.advance-groups') }}" wire:navigate class="text-sm text-[var(--color-erp-accent)] hover:underline">Advance groups</a>
            <h1 class="mt-1 text-lg font-semibold text-slate-800">{{ $group->name }}</h1>
            {{-- <p class="text-sm text-slate-500">
                Code {{ $group->code }}
                · {{ $group->payPeriod?->year }}-{{ str_pad((string) $group->payPeriod?->month, 2, '0', STR_PAD_LEFT) }}
                · {{ $group->scheduled_date?->toDateString() }}
                · {{ $group->status->value }}
                @if ($approvalPending)
                    · Waiting approval
                @endif
                @if ($group->percentage !== null)
                    · Suggest {{ $group->percentage }}%
                @endif
            </p> --}}
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-action-icon-button variant="template" label="Template" wire:click="downloadTemplate" />
            <x-action-icon-button variant="excel" label="Excel" wire:click="downloadExcel" />
            <x-action-icon-button variant="excel" label="Signature Excel" wire:click="downloadSignature" />
            @if ($canDownloadDetailPdf)
                <x-action-icon-button variant="pdf" label="Download PDF" wire:click="downloadDetailPdf" />
            @endif
            @if ($canDownloadSignaturePdf)
                <x-action-icon-button variant="pdf" label="Signature PDF" wire:click="downloadSignaturePdf" />
            @endif
            @if ($canRequestApproval)
                <button
                    type="button"
                    wire:click="requestApproval"
                    class="rounded border border-sky-500 bg-sky-50 px-3 py-1.5 text-sm font-medium text-sky-700 hover:bg-sky-100"
                >Approval request</button>
            @endif
            @if ($canSubmitForApproval)
                <button
                    type="button"
                    wire:click="submitForApproval"
                    class="rounded bg-green-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-green-700"
                >Approval</button>
            @endif
            @if ($canCancelAndRestart)
                <button
                    type="button"
                    wire:click="cancel"
                    wire:confirm="Cancel this group and start again from step 1? Current employee lines will be cleared."
                    class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
                >Cancel and start again</button>
            @endif
            @if ($canPay && $isApproved)
                <button
                    type="button"
                    wire:click="openPaidForm"
                    class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
                >Mark paid</button>
            @endif
        </div>
    </div>

    @if ($workflowStep > 0)
        <ol class="mb-4 flex flex-wrap gap-2 text-xs">
            @foreach ([
                1 => 'Advance request',
                2 => 'Advance approval request',
                3 => 'Edit approval amount',
                4 => 'All advance approval',
                5 => 'Payroll paid',
            ] as $step => $label)
                <li @class([
                    'rounded border px-2 py-1',
                    'border-[var(--color-erp-accent)] bg-[var(--color-erp-accent)] text-white' => $workflowStep === $step,
                    'border-emerald-300 bg-emerald-50 text-emerald-800' => $workflowStep > $step,
                    'border-slate-200 bg-white text-slate-500' => $workflowStep < $step,
                ])>{{ $step }}. {{ $label }}</li>
            @endforeach
        </ol>
    @endif

    @if ($formError)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
    @endif
    @if ($notice !== '')
        <div class="mb-3 rounded bg-slate-100 px-3 py-2 text-sm text-slate-700">{{ $notice }}</div>
    @endif

    @if ($canEditEmployees)
        <div class="mb-4 max-w-xl rounded border bg-white p-4">
            <h2 class="text-sm font-semibold text-slate-800">Upload Excel</h2>
            <p class="mt-1 text-xs text-slate-500">
                1. Click Template (top) and fill Amount.
                2. Choose the file here, wait for upload, then Import.
                The employee list appears below after a successful import.
            </p>
            <div class="mt-3">
                <input type="file" wire:model="upload" class="w-full text-sm" accept=".xlsx,.xls,.csv">
                <div wire:loading wire:target="upload" class="mt-1 text-xs text-slate-500">Uploading file…</div>
                @error('upload') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <button
                type="button"
                wire:click="import"
                wire:loading.attr="disabled"
                class="mt-3 rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white disabled:opacity-50"
            >Import</button>
        </div>
    @endif

    @if ($hasEmployees)
        <div class="mb-2 text-xs font-medium text-gray-600">Employees in this group</div>
        <div class="overflow-hidden rounded bg-white shadow">
            <table class="min-w-full text-sm">
                <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                    <tr>
                        @unless ($isPaid)
                            <th class="px-3 py-2 w-10">
                                <input
                                    type="checkbox"
                                    aria-label="Select all employees in group"
                                    wire:click="toggleAllAdvances"
                                    @checked($allAdvancesSelected)
                                />
                            </th>
                        @endunless
                        <th class="px-3 py-2">Emp no</th>
                        <th class="px-3 py-2">Employee name</th>
                        <th class="px-3 py-2">Request amount</th>
                        <th class="px-3 py-2">Approved amount</th>
                       
                        <th class="px-3 py-2">Last month net</th>
                        <th class="px-3 py-2">Last month gross</th>
                        <th class="px-3 py-2">Now earning</th>
                        <th class="px-3 py-2">Suggest advance amount</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Paid month</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        @php($isEditing = $editingAdvanceId === $line['advance']->id)
                        @php($canEditRequest = $canEditEmployees && $line['advance']->status === $pending)
                        @php($canEditApproved = $isReview && $line['advance']->status === $approved)
                        <tr class="border-t" wire:key="adv-line-{{ $line['advance']->id }}">
                            @unless ($isPaid)
                                <td class="px-3 py-2">
                                    <input type="checkbox" wire:model="selectedAdvanceIds" value="{{ $line['advance']->id }}" />
                                </td>
                            @endunless
                            <td class="px-3 py-2">{{ $line['employee_no'] }}</td>
                            <td class="px-3 py-2">{{ $line['employee_name'] !== '' ? $line['employee_name'] : '—' }}</td>
                            <td class="px-3 py-2">
                                @if ($canEditRequest && $isEditing)
                                    <input type="text" wire:model="editAmounts.{{ $line['advance']->id }}" class="w-28 rounded border px-2 py-1 text-sm">
                                    @error('editAmounts.'.$line['advance']->id)
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                @else
                                    {{ \App\Support\MoneyDisplay::format($line['amount']) }}
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                @if ($canEditApproved && $isEditing)
                                    <input type="text" wire:model="editAmounts.{{ $line['advance']->id }}" class="w-28 rounded border px-2 py-1 text-sm">
                                    @error('editAmounts.'.$line['advance']->id)
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                @else
                                    {{ \App\Support\MoneyDisplay::format($line['approved_amount'] ?? '—') }}
                                @endif
                            </td>
                           
                            <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($line['net_salary'] ?? '—') }}</td>
                            <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($line['last_month_gross'] ?? '—') }}</td>
                            <td class="px-3 py-2">
                                @if ($line['now_earning'] !== null && $line['advance']->employment_id)
                                    <button
                                        type="button"
                                        wire:click="openNowEarning({{ $line['advance']->employment_id }})"
                                        class="text-[var(--color-erp-accent)] hover:underline"
                                        title="View name and amount list"
                                    >{{ \App\Support\MoneyDisplay::format($line['now_earning']) }}</button>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($line['suggest'] ?? '—') }}</td>
                            <td class="px-3 py-2">{{ $line['status'] }}</td>
                            <td class="px-3 py-2">{{ $line['paid_month'] ?? '—' }}</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @if ($canEditRequest || $canEditApproved)
                                    @if ($isEditing)
                                        <button type="button" wire:click="saveAmount({{ $line['advance']->id }})" class="text-sm text-[var(--color-erp-accent)]">Save</button>
                                        <button type="button" wire:click="cancelEditAmount" class="ml-2 text-sm text-slate-600">Cancel</button>
                                    @else
                                        <button type="button" wire:click="editAmount({{ $line['advance']->id }})" class="text-sm text-[var(--color-erp-accent)]">Edit</button>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($breakdownEmploymentId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-2xl rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Now earning</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $breakdownEmployeeLabel }}</p>

                @if ($nowEarningBreakdown === null)
                    <p class="mt-4 text-sm text-slate-600">Now earning cannot be calculated for this employee (for example, no compensation on the period end date).</p>
                @else
                    <div class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                        <div class="rounded bg-slate-50 px-3 py-2">Gross <span class="font-medium">{{ \App\Support\MoneyDisplay::format($nowEarningBreakdown['gross']) }}</span></div>
                        <div class="rounded bg-slate-50 px-3 py-2">Deductions <span class="font-medium">{{ \App\Support\MoneyDisplay::format($nowEarningBreakdown['total_deductions']) }}</span></div>
                        <div class="rounded bg-slate-50 px-3 py-2">Net <span class="font-medium">{{ \App\Support\MoneyDisplay::format($nowEarningBreakdown['net']) }}</span></div>
                    </div>
                    @if (! empty($nowEarningBreakdown['attendance']))
                        <h3 class="mt-4 text-sm font-semibold text-slate-700">Attendance details</h3>
                        <div class="mt-2 grid grid-cols-2 gap-2 rounded border bg-white p-3 text-sm sm:grid-cols-5">
                            @foreach ($nowEarningBreakdown['attendance'] as $item)
                                <div class="rounded bg-slate-50 px-2 py-1.5">
                                    <div class="text-xs text-slate-500">{{ $item['label'] }}</div>
                                    <div class="font-medium text-slate-800">{{ $item['value'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif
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
                                        <td class="px-3 py-2 text-right font-medium">{{ \App\Support\MoneyDisplay::format($payLine['amount']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="mt-4 flex justify-end">
                    <x-action-icon-button variant="close" wire:click="closeNowEarning" />
                </div>
            </div>
        </div>
    @endif

    @if ($showPaidForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Mark group paid</h2>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif

                <div class="mt-4 grid gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Paid on</label>
                        <input type="date" wire:model="paidOn" class="w-full rounded border px-2 py-1.5 text-sm">
                        @error('paidOn') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Payment reference</label>
                        <input type="text" wire:model="paymentReference" class="w-full rounded border px-2 py-1.5 text-sm" placeholder="Cheque / voucher no.">
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closePaidForm" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">Cancel</button>
                    <button
                        type="button"
                        wire:click="markPaid"
                        class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
                    >Confirm paid</button>
                </div>
            </div>
        </div>
    @endif
</div>
