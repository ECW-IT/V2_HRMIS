<div class="p-4">
    @if ($formError && ! $showForm && ! $showPaidForm && ! $showConvertForm && ! $showSyncForm)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
    @endif
    @if ($notice !== '' && ! $showSyncForm)
        <div class="mb-3 rounded bg-slate-100 px-3 py-2 text-sm text-slate-700">{{ $notice }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Salary advances</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="openSyncForm"
                class="rounded border border-sky-500 bg-sky-50 px-3 py-1.5 text-sm font-medium text-sky-700 hover:bg-sky-100"
            >Sync from API</button>
            @if ($canPay)
                <button
                    type="button"
                    wire:click="openPaidForm"
                    class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
                >Paid</button>
            @endif
            <button type="button" wire:click="openCreate" class="rounded border px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Add advance</button>
        </div>
    </div>

    <div class="mb-3 grid max-w-3xl gap-3 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Pay period</label>
            <select wire:model.live="filterPayPeriodId" class="w-full rounded border px-2 py-1.5 text-sm">
                <option value="">All periods</option>
                @foreach ($periods as $period)
                    <option value="{{ $period->id }}">{{ $period->year }}-{{ str_pad((string) $period->month, 2, '0', STR_PAD_LEFT) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Employee no or name</label>
            <input
                type="text"
                wire:model.live.debounce.300ms="filterEmployee"
                class="w-full rounded border px-2 py-1.5 text-sm"
                placeholder="Search employee"
            >
        </div>
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2 w-10">
                        <input
                            type="checkbox"
                            aria-label="Select all advances"
                            wire:click="toggleAllAdvances"
                            @checked($allAdvancesSelected)
                        />
                    </th>
                    <th class="px-3 py-2">Employee</th>
                    <th class="px-3 py-2">Employee name</th>
                    <th class="px-3 py-2">Date</th>
                    <th class="px-3 py-2">Amount</th>
                    <th class="px-3 py-2">Approved amount</th>
                    <th class="px-3 py-2">Paid date</th>
                    <th class="px-3 py-2">Code</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($advances as $advance)
                    <tr class="border-t" wire:key="adv-{{ $advance->id }}">
                        <td class="px-3 py-2">
                            @if ($advance->status === $pending || $advance->status === $approved)
                                <input type="checkbox" wire:model="selectedAdvanceIds" value="{{ $advance->id }}" />
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $advance->employment?->employee_no }}</td>
                        <td class="px-3 py-2">{{ $advance->employment?->person?->name_with_initials ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $advance->requested_on?->toDateString() ?? '—' }}</td>
                        <td class="px-3 py-2 font-medium">{{ $advance->amount }}</td>
                        <td class="px-3 py-2">{{ $advance->approved_amount ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $advance->paid_on?->toDateString() ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $advance->cashier_code ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $advance->status->value }}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            @if ($advance->status === $pending || $advance->status === $approved)
                                <button type="button" wire:click="cancel({{ $advance->id }})" class="text-sm text-slate-700">Cancel</button>
                            @endif
                            @if ($canConvert && $advance->status === $paid)
                                <button type="button" wire:click="openConvertForm({{ $advance->id }})" class="ml-2 text-sm text-[var(--color-erp-accent)]">Convert to loan</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-3 py-6 text-center text-slate-500">No advances yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showSyncForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-5xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Sync employee advances from API</h2>
                <p class="mt-1 text-sm text-slate-500">Pull cashier cash movements for the selected month. Instalments 1 create a paid advance; more than 1 convert to a loan.</p>

                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif
                @if ($notice !== '')
                    <div class="mt-3 rounded bg-slate-100 px-3 py-2 text-sm text-slate-700">{{ $notice }}</div>
                @endif

                <div class="mt-4 flex flex-wrap items-end gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Month</label>
                        <input type="month" wire:model="syncMonth" class="rounded border px-2 py-1.5 text-sm">
                        @error('syncMonth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <button
                        type="button"
                        wire:click="loadCashierAdvances"
                        class="rounded bg-sky-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-sky-700"
                    >Load</button>
                    <button
                        type="button"
                        wire:click="syncSelectedCashierAdvances"
                        class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
                    >Sync selected</button>
                    <button
                        type="button"
                        wire:click="syncAllCashierAdvances"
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
                                <th class="px-3 py-2">Instalments</th>
                                <th class="px-3 py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($syncPreview as $row)
                                <tr class="border-t" wire:key="sync-{{ $row['key'] }}">
                                    <td class="px-3 py-2">
                                        @if (($row['status'] ?? '') === 'new')
                                            <input type="checkbox" wire:model="selectedSyncKeys" value="{{ $row['key'] }}" />
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">{{ $row['employee_no'] }}</td>
                                    <td class="px-3 py-2">{{ $row['employee_name'] ?? '—' }}</td>
                                    <td class="px-3 py-2 font-medium">{{ $row['amount'] }}</td>
                                    <td class="px-3 py-2">{{ $row['advance_month'] ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['code'] !== '' ? $row['code'] : '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['instalments'] }}</td>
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
                                    <td colspan="8" class="px-3 py-6 text-center text-slate-500">Load a month to preview cashier advances.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 flex justify-end">
                    <button type="button" wire:click="closeSyncForm" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showConvertForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Convert to loan</h2>
                <p class="mt-1 text-sm text-slate-500">Set instalments and the first recovery month.</p>

                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif

                <div class="mt-4 grid gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Instalments</label>
                        <input type="number" min="1" max="60" wire:model="convertInstalments" class="w-full rounded border px-2 py-1.5 text-sm">
                        @error('convertInstalments') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">First month</label>
                        <input type="date" wire:model="convertFirstMonth" class="w-full rounded border px-2 py-1.5 text-sm">
                        @error('convertFirstMonth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeConvertForm" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">Cancel</button>
                    <button
                        type="button"
                        wire:click="convertToLoan"
                        class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
                    >Convert</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showPaidForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Mark paid</h2>
                <p class="mt-1 text-sm text-slate-500">Enter payment details. Instalments and first month convert the advance to a loan after payment.</p>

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
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Instalments</label>
                        <input type="number" min="1" max="60" wire:model="convertInstalments" class="w-full rounded border px-2 py-1.5 text-sm">
                        @error('convertInstalments') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">First month</label>
                        <input type="date" wire:model="convertFirstMonth" class="w-full rounded border px-2 py-1.5 text-sm">
                        @error('convertFirstMonth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closePaidForm" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">Cancel</button>
                    <button
                        type="button"
                        wire:click="confirmPaid"
                        class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
                    >Confirm paid</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-3xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Add advance</h2>
                <p class="mt-1 text-sm text-slate-500">Casual saves a single advance. Advance group adds an employee to a group card.</p>

                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Type</label>
                        <div class="flex flex-wrap gap-4 text-sm">
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" wire:model.live="advanceType" value="casual" class="rounded border">
                                Casual
                            </label>
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" wire:model.live="advanceType" value="group" class="rounded border">
                                Advance group
                            </label>
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Request date</label>
                        <input type="date" wire:model="requestDate" class="w-full rounded border px-3 py-2 text-sm">
                        @error('requestDate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Month</label>
                        <select wire:model.live="formPayPeriodId" class="w-full rounded border px-3 py-2 text-sm">
                            <option value="">Choose a month</option>
                            @foreach ($periods as $period)
                                <option value="{{ $period->id }}">{{ $period->year }}-{{ str_pad((string) $period->month, 2, '0', STR_PAD_LEFT) }}</option>
                            @endforeach
                        </select>
                        @error('formPayPeriodId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    @if ($advanceType === 'group')
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-gray-600">Advance group</label>
                            <select wire:model="advanceGroupId" class="w-full rounded border px-3 py-2 text-sm">
                                <option value="">Choose a group</option>
                                @foreach ($advanceGroups as $group)
                                    <option value="{{ $group->id }}">{{ $group->name }}</option>
                                @endforeach
                            </select>
                            @error('advanceGroupId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            @if ($formPayPeriodId !== '' && $advanceGroups->isEmpty())
                                <p class="mt-1 text-xs text-slate-500">No open groups for this month. Create one under Advance groups.</p>
                            @endif
                        </div>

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

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                            <input type="text" wire:model="amount" class="w-full rounded border px-3 py-2 text-sm">
                            @error('amount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @else
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Casual date</label>
                            <input type="date" wire:model="casualDate" class="w-full rounded border px-3 py-2 text-sm">
                            @error('casualDate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                            <input type="text" wire:model="amount" class="w-full rounded border px-3 py-2 text-sm">
                            @error('amount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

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

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                            <input type="text" wire:model="reason" class="w-full rounded border px-3 py-2 text-sm">
                        </div>
                    @endif
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">
                        {{ $advanceType === 'group' ? 'Add to group' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
