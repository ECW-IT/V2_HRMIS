<div class="p-4">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('payroll.advance-groups') }}" wire:navigate class="text-sm text-[var(--color-erp-accent)] hover:underline">Advance groups</a>
            <h1 class="mt-1 text-lg font-semibold text-slate-800">{{ $group->name }}</h1>
            <p class="text-sm text-slate-500">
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
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="downloadTemplate" class="rounded border px-2 py-1 text-sm">Template</button>
            <button type="button" wire:click="downloadExcel" class="rounded border px-2 py-1 text-sm">Excel</button>
            <button type="button" wire:click="downloadSignature" class="rounded border px-2 py-1 text-sm">Signature Excel</button>
            @if ($canDownloadDetailPdf)
                <button type="button" wire:click="downloadDetailPdf" class="rounded border px-2 py-1 text-sm">Download PDF</button>
            @endif
            @if ($canDownloadSignaturePdf)
                <button type="button" wire:click="downloadSignaturePdf" class="rounded border px-2 py-1 text-sm">Signature PDF</button>
            @endif
            @if ($canRequestApproval)
                <button type="button" wire:click="requestApproval" class="rounded bg-[var(--color-erp-accent)] px-2 py-1 text-sm text-white">Request approval</button>
            @endif
            @if ($canApproveAll)
                <button type="button" wire:click="approveAll" class="rounded bg-[var(--color-erp-accent)] px-2 py-1 text-sm text-white">Approve all</button>
            @endif
            @if ($isOpen || $approvalPending)
                <button type="button" wire:click="cancel" class="rounded border px-2 py-1 text-sm">Cancel group</button>
            @endif
            @if ($canPay && $isApproved)
                <button type="button" wire:click="markPaid" class="rounded bg-[var(--color-erp-accent)] px-2 py-1 text-sm text-white">Mark paid</button>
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

    @if ($canPay && $isApproved)
        <div class="mb-3 grid max-w-xl gap-3 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Paid on</label>
                <input type="date" wire:model="paidOn" class="w-full rounded border px-2 py-1.5 text-sm">
                @error('paidOn') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Payment reference</label>
                <input type="text" wire:model="paymentReference" class="w-full rounded border px-2 py-1.5 text-sm">
            </div>
        </div>
    @endif

    @if ($canEditEmployees)
        <div class="mb-4 grid gap-3 rounded border bg-white p-3 lg:grid-cols-2">
            <div>
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <label class="block text-xs font-medium text-gray-600">Add employees</label>
                    <button type="button" wire:click="addSelected" class="rounded border px-2 py-1 text-sm">Add selected</button>
                </div>
                <div class="max-h-56 overflow-auto rounded border">
                    <table class="min-w-full text-sm">
                        <thead class="erp-thead text-xs uppercase sticky top-0">
                            <tr>
                                <th class="px-2 py-1.5 w-10">
                                    <input
                                        type="checkbox"
                                        aria-label="Select all employees"
                                        wire:click="toggleAllEmployments"
                                        @checked($allEmploymentsSelected)
                                        @disabled($employments->isEmpty())
                                    />
                                </th>
                                <th class="px-2 py-1.5 text-left">Emp no</th>
                                <th class="px-2 py-1.5 text-left">Name</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($employments as $employment)
                                <tr class="border-t" wire:key="add-emp-{{ $employment->id }}">
                                    <td class="px-2 py-1.5">
                                        <input type="checkbox" wire:model="selectedEmploymentIds" value="{{ $employment->id }}" />
                                    </td>
                                    <td class="px-2 py-1.5">{{ $employment->employee_no }}</td>
                                    <td class="px-2 py-1.5">{{ $employment->person?->name_with_initials }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-2 py-4 text-center text-slate-500">No employees left to add.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Upload Excel</label>
                <input type="file" wire:model="upload" class="w-full text-sm">
                @error('upload') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                <button type="button" wire:click="import" class="mt-2 rounded border px-2 py-1 text-sm">Import</button>
            </div>
        </div>
    @endif

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Emp no</th>
                    <th class="px-3 py-2">Request amount</th>
                    <th class="px-3 py-2">Approved amount</th>
                    <th class="px-3 py-2">Last month net</th>
                    <th class="px-3 py-2">Last month gross</th>
                    <th class="px-3 py-2">Now earning</th>
                    <th class="px-3 py-2">Suggest advance amount</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($lines as $line)
                    @php($isEditing = $editingAdvanceId === $line['advance']->id)
                    @php($canEditRequest = $canEditEmployees && $line['advance']->status === $pending)
                    @php($canEditApproved = $isReview && $line['advance']->status === $approved)
                    <tr class="border-t" wire:key="adv-line-{{ $line['advance']->id }}">
                        <td class="px-3 py-2">{{ $line['employee_no'] }}</td>
                        <td class="px-3 py-2">
                            @if ($canEditRequest && $isEditing)
                                <input type="text" wire:model="editAmounts.{{ $line['advance']->id }}" class="w-28 rounded border px-2 py-1 text-sm">
                                @error('editAmounts.'.$line['advance']->id)
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            @else
                                {{ $line['amount'] }}
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            @if ($canEditApproved && $isEditing)
                                <input type="text" wire:model="editAmounts.{{ $line['advance']->id }}" class="w-28 rounded border px-2 py-1 text-sm">
                                @error('editAmounts.'.$line['advance']->id)
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            @else
                                {{ $line['approved_amount'] ?? '—' }}
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $line['net_salary'] ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $line['last_month_gross'] ?? '—' }}</td>
                        <td class="px-3 py-2">
                            @if ($line['now_earning'] !== null && $line['advance']->employment_id)
                                <button
                                    type="button"
                                    wire:click="openNowEarning({{ $line['advance']->employment_id }})"
                                    class="text-[var(--color-erp-accent)] hover:underline"
                                    title="View name and amount list"
                                >{{ $line['now_earning'] }}</button>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $line['suggest'] ?? '—' }}</td>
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
                @empty
                    <tr>
                        <td colspan="8" class="px-3 py-6 text-center text-slate-500">No employees in this group yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($breakdownEmploymentId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-2xl rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Now earning</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $breakdownEmployeeLabel }}</p>

                @if ($nowEarningBreakdown === null)
                    <p class="mt-4 text-sm text-slate-600">No attendance summary for this pay period, so now earning cannot be calculated.</p>
                @else
                    <div class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                        <div class="rounded bg-slate-50 px-3 py-2">Gross <span class="font-medium">{{ $nowEarningBreakdown['gross'] }}</span></div>
                        <div class="rounded bg-slate-50 px-3 py-2">Deductions <span class="font-medium">{{ $nowEarningBreakdown['total_deductions'] }}</span></div>
                        <div class="rounded bg-slate-50 px-3 py-2">Net <span class="font-medium">{{ $nowEarningBreakdown['net'] }}</span></div>
                    </div>
                    <div class="mt-3 max-h-80 overflow-auto rounded border">
                        <table class="min-w-full text-sm">
                            <thead class="erp-thead text-xs uppercase">
                                <tr>
                                    <th class="px-3 py-2 text-left">Name</th>
                                    <th class="px-3 py-2 text-left">Kind</th>
                                    <th class="px-3 py-2 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($nowEarningBreakdown['lines'] as $payLine)
                                    <tr class="border-t">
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
