<div class="p-4">
    @if ($formError && ! $showForm && ! $showSchedule && ! $showBreakForm && ! $showCombineForm && ! $showSyncForm)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
    @endif
    @if ($notice !== '' && ! $showSyncForm)
        <div class="mb-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $notice }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Loans</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canManage)
                <button
                    type="button"
                    wire:click="openSyncForm"
                    class="rounded border border-sky-500 bg-sky-50 px-3 py-1.5 text-sm font-medium text-sky-700 hover:bg-sky-100"
                >Sync from API</button>
            @endif
            <x-action-icon-button variant="excel" label="Download Excel" wire:click="downloadExcel" />
            @if ($canManage)
                <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New loan</button>
            @endif
        </div>
    </div>

    <div class="mb-3 grid max-w-3xl gap-3 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Emp no</label>
            <input
                type="text"
                wire:model.live.debounce.300ms="filterEmployee"
                class="w-full rounded border px-2 py-1.5 text-sm"
                placeholder="Search emp no or name"
            >
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Status</label>
            <select wire:model.live="filterStatus" class="w-full rounded border px-2 py-1.5 text-sm">
                {{-- <option value="OPEN">Active and pending</option> --}}
                <option value="ACTIVE">Active</option>
                <option value="PENDING">Pending</option>
                <option value="PAID">Paid</option>
                {{-- <option value="SETTLED">Settled</option> --}}
                <option value="OPEN">All</option>
            </select>
        </div>
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">No.</th>
                    <th class="px-3 py-2">Emp no</th>
                    <th class="px-3 py-2">Emp name</th>
                    <th class="px-3 py-2">Loan amount</th>
                    <th class="px-3 py-2">Pending amount</th>
                    <th class="px-3 py-2">Pending instalments</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($loans as $loan)
                    <tr class="border-t" wire:key="loan-{{ $loan->id }}">
                        <td class="px-3 py-2">{{ $loop->iteration }}</td>
                        <td class="px-3 py-2">{{ $loan->employment?->employee_no }}</td>
                        <td class="px-3 py-2">{{ $loan->employment?->person?->name_with_initials ?? '—' }}</td>
                        <td class="px-3 py-2 font-medium">{{ \App\Support\MoneyDisplay::format($loan->amount) }}</td>
                        <td class="px-3 py-2">{{ number_format((float) ($loan->pending_amount ?? 0), 2, '.', ',') }}</td>
                        <td class="px-3 py-2">{{ (int) ($loan->pending_instalments ?? 0) }}</td>
                        <td class="px-3 py-2">{{ $loan->status->value }}</td>
                        <td class="px-3 py-2">
                            <div class="flex flex-wrap items-center justify-end gap-1">
                                <x-action-icon-button variant="schedule" label="Schedule" wire:click="openSchedule({{ $loan->id }})" />
                                @if ($canManage && $loan->status === $pending)
                                    <x-action-icon-button variant="edit" label="Edit" wire:click="openEdit({{ $loan->id }})" />
                                @endif
                                @if ($canManage && $loan->status === $active && (int) ($loan->pending_instalments ?? 0) > 0)
                                    <x-action-icon-button variant="break" label="Break" wire:click="openBreak({{ $loan->id }})" />
                                    <x-action-icon-button variant="combine" label="Combine" wire:click="openCombine({{ $loan->id }})" />
                                @endif
                                @if ($canManage && ($loan->status === $pending || $loan->status === $approved))
                                    <x-action-icon-button variant="cancel" label="Cancel" wire:click="cancel({{ $loan->id }})" wire:confirm="Cancel this loan?" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">No loans yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showSchedule)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-3xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-slate-800">Loan schedule</h2>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $scheduleLoan?->loan_no }}
                            · {{ $scheduleLoan?->employment?->employee_no }}
                            · {{ $scheduleLoan?->employment?->person?->name_with_initials }}
                        </p>
                    </div>
                    <x-action-icon-button variant="close" label="Close" wire:click="closeSchedule" />
                </div>

                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif

                @if ($showGraceReason)
                    <div class="mt-3 rounded border border-amber-200 bg-amber-50 p-3">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Grace reason</label>
                        <input type="text" wire:model="graceReason" class="w-full rounded border px-2 py-1.5 text-sm" placeholder="At least 5 characters">
                        @error('graceReason') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        <div class="mt-2 flex justify-end gap-2">
                            <button type="button" wire:click="cancelGracePrompt" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                            <button type="button" wire:click="confirmGrace" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Apply grace</button>
                        </div>
                    </div>
                @endif

                <div class="mt-4 overflow-hidden rounded border">
                    <table class="min-w-full text-sm">
                        <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                            <tr>
                                <th class="px-3 py-2">Month</th>
                                <th class="px-3 py-2">Amount</th>
                                <th class="px-3 py-2">Paid status</th>
                                <th class="px-3 py-2">Grace month</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($scheduleRows as $row)
                                <tr class="border-t" wire:key="sched-{{ $row->id }}">
                                    <td class="px-3 py-2">{{ $row->due_month->format('Y-m') }}</td>
                                    <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($row->amount) }}</td>
                                    <td class="px-3 py-2">
                                        @if ($row->status === $recovered)
                                            Paid
                                        @elseif ($row->status === $moved)
                                            Grace
                                        @elseif ($row->status === $due)
                                            Unpaid
                                        @elseif ($row->status->value === 'COMBINED')
                                            Combined
                                        @else
                                            {{ $row->status->value }}
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        @if ($canManage && $row->status === $due)
                                            <label class="inline-flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    class="rounded border-slate-300"
                                                    wire:click.prevent="beginGrace({{ $row->id }})"
                                                    @checked($showGraceReason && $graceInstalmentId === $row->id)
                                                >
                                                <span class="text-xs text-slate-600">Add grace</span>
                                            </label>
                                        @elseif ($row->status === $moved)
                                            <span class="text-xs text-amber-700">Applied</span>
                                        @else
                                            <span class="text-xs text-slate-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-3 py-6 text-center text-slate-500">No instalments yet. They appear after approval.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @if ($showBreakForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-3xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Break loan</h2>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif

                <div class="mt-4 overflow-hidden rounded border">
                    <table class="min-w-full text-sm">
                        <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                            <tr>
                                <th class="px-3 py-2 w-10"></th>
                                <th class="px-3 py-2">Month</th>
                                <th class="px-3 py-2">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($breakDueRows as $row)
                                <tr class="border-t" wire:key="break-{{ $row->id }}">
                                    <td class="px-3 py-2">
                                        <input type="checkbox" wire:model.live="breakInstalmentIds" value="{{ $row->id }}" />
                                    </td>
                                    <td class="px-3 py-2">{{ $row->due_month->format('Y-m') }}</td>
                                    <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($row->amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Loan type</label>
                        <select wire:model="breakLoanTypeCode" class="w-full rounded border px-2 py-1.5 text-sm">
                            <option value="">Choose a type</option>
                            @foreach ($loanTypes as $type)
                                <option value="{{ $type->code }}">{{ $type->code }} — {{ $type->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">First month</label>
                        <input type="month" wire:model="breakFirstMonth" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                        <input type="text" wire:model="breakAmount" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Instalments</label>
                        <input type="number" wire:model="breakInstalments" min="1" max="60" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                        <input type="text" wire:model="breakReason" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeBreakForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="saveBreak" class="rounded bg-amber-600 px-3 py-1.5 text-sm text-white">Break loan</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showCombineForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-3xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Combine loans</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $combineEmployeeLabel }}
                    · Select unpaid instalments from at least two loans.
                </p>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif

                <div class="mt-4 overflow-hidden rounded border">
                    <table class="min-w-full text-sm">
                        <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                            <tr>
                                <th class="px-3 py-2 w-10"></th>
                                <th class="px-3 py-2">Loan</th>
                                <th class="px-3 py-2">Month</th>
                                <th class="px-3 py-2">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($combineDueRows as $row)
                                <tr class="border-t" wire:key="combine-{{ $row->id }}">
                                    <td class="px-3 py-2">
                                        <input type="checkbox" wire:model.live="combineInstalmentIds" value="{{ $row->id }}" />
                                    </td>
                                    <td class="px-3 py-2">{{ $row->loan?->loan_no }} · {{ $row->loan?->loanType?->code }}</td>
                                    <td class="px-3 py-2">{{ $row->due_month->format('Y-m') }}</td>
                                    <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($row->amount) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-3 py-6 text-center text-slate-500">No unpaid instalments.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Loan type</label>
                        <select wire:model="combineLoanTypeCode" class="w-full rounded border px-2 py-1.5 text-sm">
                            <option value="">Choose a type</option>
                            @foreach ($loanTypes as $type)
                                <option value="{{ $type->code }}">{{ $type->code }} — {{ $type->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">First month</label>
                        <input type="month" wire:model="combineFirstMonth" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Amount total</label>
                        <input type="text" wire:model="combineAmount" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Instalments</label>
                        <input type="number" wire:model="combineInstalments" min="1" max="60" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Reference</label>
                        <input type="text" wire:model="combineReference" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Upload</label>
                        <input type="file" wire:model="combineUpload" accept=".pdf,.jpg,.jpeg,.png" class="w-full rounded border px-2 py-1.5 text-sm">
                        @error('combineUpload') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                        <input type="text" wire:model="combineReason" class="w-full rounded border px-2 py-1.5 text-sm">
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeCombineForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="saveCombine" class="rounded bg-sky-600 px-3 py-1.5 text-sm text-white">Combine loans</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">{{ $editingLoanId ? 'Edit loan' : 'New loan' }}</h2>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @if ($editingLoanId === null)
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-gray-600">Employee</label>
                            <x-searchable-select
                                model="employmentId"
                                :value="$employmentId"
                                :options="$employeeOptions"
                                empty-label="Choose an employee"
                                aria-label="Employee"
                                search-placeholder="Search employee no or name"
                                input-class="w-full rounded border px-3 py-2 text-sm"
                            />
                            @error('employmentId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Loan type</label>
                        <select wire:model="loan_type_code" class="w-full rounded border px-3 py-2 text-sm">
                            <option value="">Choose a type</option>
                            @foreach ($loanTypes as $type)
                                <option value="{{ $type->code }}">{{ $type->code }} — {{ $type->name }}</option>
                            @endforeach
                        </select>
                        @error('loan_type_code') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                        <input type="text" wire:model="amount" class="w-full rounded border px-3 py-2 text-sm">
                        @error('amount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Instalments</label>
                        <input type="number" wire:model="instalments" min="1" max="60" class="w-full rounded border px-3 py-2 text-sm">
                        @error('instalments') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">First month</label>
                        <input type="month" wire:model="first_month" class="w-full rounded border px-3 py-2 text-sm">
                        @error('first_month') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                        <input type="text" wire:model="reason" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showSyncForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-6xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Sync employee loans from API</h2>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif
                @if ($notice !== '')
                    <div class="mt-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $notice }}</div>
                @endif

                <div class="mt-4 flex flex-wrap items-end gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Month</label>
                        <input type="month" wire:model="syncMonth" class="rounded border px-2 py-1.5 text-sm">
                        @error('syncMonth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <button
                        type="button"
                        wire:click="loadCashierLoans"
                        class="rounded bg-sky-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-sky-700"
                    >Load</button>
                    <button
                        type="button"
                        wire:click="syncSelectedCashierLoans"
                        class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
                    >Sync selected</button>
                    <button
                        type="button"
                        wire:click="syncAllCashierLoans"
                        class="rounded border px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >Sync all</button>
                </div>

                <div class="mt-4 overflow-hidden rounded border">
                    <table class="min-w-full text-sm">
                        <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                            <tr>
                                <th class="px-3 py-2 w-10"></th>
                                <th class="px-3 py-2">Emp no</th>
                                <th class="px-3 py-2">Name</th>
                                <th class="px-3 py-2">Amount</th>
                                <th class="px-3 py-2">Month</th>
                                <th class="px-3 py-2">Code</th>
                                <th class="px-3 py-2">Loan type</th>
                                <th class="px-3 py-2">Instalments</th>
                                <th class="px-3 py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($syncPreview as $index => $row)
                                <tr class="border-t" wire:key="loan-sync-{{ $row['key'] }}">
                                    <td class="px-3 py-2">
                                        @if (($row['status'] ?? '') === 'new')
                                            <input type="checkbox" wire:model="selectedSyncKeys" value="{{ $row['key'] }}" />
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">{{ $row['employee_no'] }}</td>
                                    <td class="px-3 py-2">{{ $row['employee_name'] ?? '—' }}</td>
                                    <td class="px-3 py-2 font-medium">{{ \App\Support\MoneyDisplay::format($row['amount']) }}</td>
                                    <td class="px-3 py-2">{{ $row['loan_month'] ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['code'] !== '' ? $row['code'] : '—' }}</td>
                                    <td class="px-3 py-2">
                                        @if (($row['status'] ?? '') === 'new')
                                            <select wire:model="syncLoanTypeCodes.{{ $index }}" class="w-full rounded border px-2 py-1 text-sm">
                                                <option value="">Select type</option>
                                                @foreach ($loanTypes as $type)
                                                    <option value="{{ $type->code }}">{{ $type->name }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        @if (($row['status'] ?? '') === 'new')
                                            <input type="number" min="1" max="60" wire:model="syncInstalments.{{ $index }}" class="w-20 rounded border px-2 py-1 text-sm">
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        @if (($row['status'] ?? '') === 'new')
                                            <span class="text-emerald-700">New</span>
                                        @elseif (($row['status'] ?? '') === 'exists')
                                            <span class="text-slate-500">Exists</span>
                                        @else
                                            <span class="text-red-600">Unmatched</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="px-3 py-6 text-center text-slate-500">Load a month to preview cashier loans.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 flex justify-end">
                    <x-action-icon-button variant="close" wire:click="closeSyncForm" />
                </div>
            </div>
        </div>
    @endif
</div>
