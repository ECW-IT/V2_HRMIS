<div class="p-4">
    @if ($notice)
        <div class="mb-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $notice }}</div>
    @endif
    @if ($formError && ! $showCompensationForm && ! $showComponentForm)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Compensation</h1>
        </div>
        @if ($canManage)
            <div class="flex gap-2">
                <button type="button" wire:click="openCompensation" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">
                    {{ $current ? 'Change compensation' : 'New compensation' }}
                </button>
                <button type="button" wire:click="openComponent" class="rounded border px-3 py-1.5 text-sm">Add component</button>
            </div>
        @endif
    </div>

    <div class="mb-4 max-w-md">
        <label class="mb-1 block text-xs font-medium text-gray-600">Employee</label>
        <select wire:model.live="employmentId" class="w-full rounded border px-2 py-1.5 text-sm">
            <option value="">Choose an employee</option>
            @foreach ($employments as $row)
                <option value="{{ $row->id }}">{{ $row->employee_no }} — {{ $row->person?->first_name }} {{ $row->person?->last_name }}</option>
            @endforeach
        </select>
    </div>

    @if ($employment)
        <div class="mb-4 rounded bg-white p-4 shadow">
            <h2 class="mb-2 text-sm font-semibold text-slate-700">Current</h2>
            @if ($current)
                <p class="text-sm text-slate-700">
                    Basic {{ \App\Support\MoneyDisplay::format($current->basic_salary) }} · {{ $current->ot_rate_mode->value }}
                    @if ($current->ot_rate !== null)
                        · OT rate {{ \App\Support\MoneyDisplay::format($current->ot_rate) }}
                    @endif
                    @if ($currentAttendanceLabel)
                        · Attendance {{ $currentAttendanceLabel }}
                    @endif
                    · from {{ $current->effective_from->toDateString() }}
                </p>
            @else
                <p class="text-sm text-slate-500">No compensation is in force today.</p>
            @endif
        </div>

        <div class="mb-4 overflow-hidden rounded bg-white shadow">
            <div class="border-b bg-slate-50 px-3 py-2 text-sm font-medium text-slate-700">History</div>
            <table class="min-w-full text-sm">
                <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-3 py-2">From</th>
                        <th class="px-3 py-2">Basic</th>
                        <th class="px-3 py-2">OT mode</th>
                        <th class="px-3 py-2">OT rate</th>
                        <th class="px-3 py-2">Attendance tier</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($history as $row)
                        <tr class="border-t">
                            <td class="px-3 py-2">{{ $row->effective_from->toDateString() }}</td>
                            <td class="px-3 py-2 font-medium">{{ \App\Support\MoneyDisplay::format($row->basic_salary) }}</td>
                            <td class="px-3 py-2">{{ $row->ot_rate_mode->value }}</td>
                            <td class="px-3 py-2">
                                @if ($row->ot_rate !== null)
                                    {{ \App\Support\MoneyDisplay::format($row->ot_rate) }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-2">{{ $historyAttendanceLabels[$row->id] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">No compensation yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="overflow-hidden rounded bg-white shadow">
            <div class="border-b bg-slate-50 px-3 py-2 text-sm font-medium text-slate-700">Components</div>
            <table class="min-w-full text-sm">
                <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-3 py-2">Code</th>
                        <th class="px-3 py-2">Amount</th>
                        <th class="px-3 py-2">From</th>
                        <th class="px-3 py-2">To</th>
                        @if ($canManage)
                            <th class="px-3 py-2"></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($components as $row)
                        <tr class="border-t">
                            <td class="px-3 py-2 font-medium">{{ $row->payComponent?->code }}</td>
                            <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($row->amount) }}</td>
                            <td class="px-3 py-2">{{ $row->effective_from->toDateString() }}</td>
                            <td class="px-3 py-2">{{ $row->effective_to?->toDateString() ?? 'Open' }}</td>
                            @if ($canManage)
                                <td class="px-3 py-2 text-right space-x-2">
                                    @if ($row->effective_to === null)
                                        <button type="button" wire:click="openEditComponent({{ $row->id }})" class="text-sm text-blue-600">Edit</button>
                                        <button type="button" wire:click="endComponent({{ $row->id }})" class="text-sm text-slate-700">End</button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">No components yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($canManage)
                <div class="border-t px-3 py-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600">End on</label>
                    <input type="date" wire:model="end_on" class="rounded border px-2 py-1.5 text-sm">
                </div>
            @endif
        </div>
    @endif

    @if ($showCompensationForm)
        <div class="mt-4 rounded bg-white p-4 shadow">
            @if ($formError)
                <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Effective from</label>
                    <input type="date" wire:model="from" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Basic salary</label>
                    <input type="text" wire:model="basic_salary" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">OT rate mode</label>
                    <select wire:model.live="ot_rate_mode" class="w-full rounded border px-3 py-2 text-sm">
                        @foreach ($modes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Fixed OT rate</label>
                    <input type="text" wire:model="ot_rate" class="w-full rounded border px-3 py-2 text-sm" @disabled($ot_rate_mode !== 'FIXED')>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Super OT Rate</label>
                    <input type="text" wire:model="super_ot_rate" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Attendance tier</label>
                    <select wire:model="attendance_tier_code" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">None</option>
                        @foreach ($tiers as $tier)
                            <option value="{{ $tier['code'] }}">{{ $tier['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                    <input type="text" wire:model="change_reason" class="w-full rounded border px-3 py-2 text-sm">
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                <button type="button" wire:click="saveCompensation" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
            </div>
        </div>
    @endif

    @if ($showComponentForm)
        <div class="mt-4 rounded bg-white p-4 shadow">
            @if ($formError)
                <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                @unless ($editingComponent)
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Employees</label>
                        <div class="max-h-40 overflow-y-auto rounded border border-slate-200 p-2">
                            @forelse ($employments as $row)
                                <label class="flex cursor-pointer items-center gap-2 rounded px-1 py-1 text-sm hover:bg-slate-50">
                                    <input type="checkbox" wire:model.live="selectedEmploymentIds" value="{{ $row->id }}" class="rounded border">
                                    {{ $row->employee_no }} — {{ $row->person?->first_name }} {{ $row->person?->last_name }}
                                </label>
                            @empty
                                <p class="px-1 py-2 text-sm text-slate-500">No employees.</p>
                            @endforelse
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Amount mode</label>
                        <div class="flex flex-wrap gap-4 text-sm">
                            <label class="flex items-center gap-2">
                                <input type="radio" wire:model.live="amountMode" value="same" class="border">
                                Same amount for all
                            </label>
                            <label class="flex items-center gap-2">
                                <input type="radio" wire:model.live="amountMode" value="different" class="border">
                                Different amount per employee
                            </label>
                        </div>
                    </div>
                @endunless
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Component</label>
                    @if ($editingComponent)
                        <input type="text" value="{{ $component_code }}" class="w-full rounded border px-3 py-2 text-sm bg-slate-50" disabled>
                    @else
                        <select wire:model="component_code" class="w-full rounded border px-3 py-2 text-sm">
                            <option value="">Choose a component</option>
                            @foreach ($payComponents as $component)
                                <option value="{{ $component->code }}">{{ $component->code }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                @if ($editingComponent || $amountMode === 'same')
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                        <input type="text" wire:model="component_amount" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                @endif
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">From</label>
                    <input type="date" wire:model="component_from" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                @unless ($editingComponent)
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">To</label>
                        <input type="date" wire:model="component_to" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                @endunless
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Note</label>
                    <input type="text" wire:model="component_note" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                @if (! $editingComponent && $amountMode === 'different')
                    <div class="sm:col-span-2 overflow-hidden rounded border">
                        <div class="border-b bg-slate-50 px-3 py-2 text-xs font-medium text-slate-600">Amount per employee</div>
                        <table class="min-w-full text-sm">
                            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                                <tr>
                                    <th class="px-3 py-2">Employee</th>
                                    <th class="px-3 py-2">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($selectedEmployments as $row)
                                    <tr class="border-t">
                                        <td class="px-3 py-2">{{ $row->employee_no }} — {{ $row->person?->first_name }} {{ $row->person?->last_name }}</td>
                                        <td class="px-3 py-2">
                                            <input type="text" wire:model="perEmployeeAmounts.{{ $row->id }}" class="w-full rounded border px-2 py-1.5 text-sm">
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="px-3 py-4 text-center text-slate-500">Select employees above.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                <button type="button" wire:click="saveComponent" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
            </div>
        </div>
    @endif
</div>
