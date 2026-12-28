<div class="p-4" x-data="{
    running: false,
    seconds: 0,
    timer: null,
    start() {
        this.running = true;
        this.seconds = 0;
        if (this.timer) {
            clearInterval(this.timer);
        }
        this.timer = setInterval(() => { this.seconds += 1; }, 1000);
    },
    stop() {
        this.running = false;
        if (this.timer) {
            clearInterval(this.timer);
            this.timer = null;
        }
    },
    label() {
        const minutes = Math.floor(this.seconds / 60);
        const rest = this.seconds % 60;
        return minutes > 0 ? (minutes + ' min ' + rest + ' sec') : (rest + ' sec');
    }
}" x-on:pay-run-processing-finished.window="stop()">
    <div
        x-show="running"
        x-cloak
        class="mb-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900"
    >
        Calculating pay run. Processing time: <span x-text="label()"></span>
    </div>
    @if ($formError)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
            <p>{{ $formError }}</p>
            @if ($showCategoryPayRulesLink && $canConfigure)
                <p class="mt-2">
                    <a href="{{ route('payroll.category-pay-rules') }}" class="font-medium underline">
                        Open category pay rules
                    </a>
                    to set HOURLY or DAILY for each missing category, then calculate again.
                </p>
            @endif
        </div>
    @endif
    @if ($notice)
        <div class="mb-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $notice }}</div>
    @endif
    @if ($processingLabel)
        <div class="mb-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $processingLabel }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-end gap-3 rounded bg-white p-3 shadow">
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="payRunYear">Year</label>
            <select id="payRunYear" wire:model.live="year" class="rounded border px-3 py-1.5 text-sm">
                @foreach ($years as $yearOption)
                    <option value="{{ $yearOption }}">{{ $yearOption }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="payRunMonth">Month</label>
            <select id="payRunMonth" wire:model.live="month" class="rounded border px-3 py-1.5 text-sm">
                @foreach ($months as $monthNumber => $monthName)
                    <option value="{{ $monthNumber }}">{{ $monthName }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="filterEmployeeNo">Employee no.</label>
            <input id="filterEmployeeNo" type="text" wire:model.live.debounce.400ms="filterEmployeeNo" placeholder="Employee no."
                class="w-36 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500" />
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="filterCallingName">Calling name</label>
            <input id="filterCallingName" type="text" wire:model.live.debounce.400ms="filterCallingName" placeholder="Calling name"
                class="w-40 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500" />
        </div>
    </div>

    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">
                @if ($run)
                    Pay run {{ sprintf('%04d-%02d', $run->payPeriod->year, $run->payPeriod->month) }}
                @else
                    Pay run
                @endif
            </h1>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($run)
                <a href="{{ route('payroll.pay-runs.summary', $run) }}" class="rounded border px-3 py-1.5 text-sm">Summary</a>
            @endif
            @if ($run && $canManage && ($run->status === $draft || $run->status === $calculated))
                <button
                    type="button"
                    wire:click="calculate"
                    x-on:click="start()"
                    wire:loading.attr="disabled"
                    wire:target="calculate"
                    class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90 disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="calculate">Calculate</span>
                    <span wire:loading wire:target="calculate">Calculating…</span>
                </button>
            @endif
            @if ($run && $canApprove && $run->status === $calculated)
                <button type="button" wire:click="approve" class="rounded border px-3 py-1.5 text-sm">Approve</button>
            @endif
            @if ($run && $canLock && $run->status === $approved)
                <button type="button" wire:click="lock" class="rounded border px-3 py-1.5 text-sm">Lock</button>
            @endif
        </div>
    </div>

    {{-- @if ($run)
    <div class="mb-4 grid gap-3 rounded bg-white p-3 shadow sm:grid-cols-3 lg:grid-cols-6">
        <div>
            <div class="text-xs text-slate-500">Sheet 1</div>
            <div class="font-medium text-slate-800">{{ $run->gross_sheet1 }}</div>
        </div>
        <div>
            <div class="text-xs text-slate-500">Sheet 2</div>
            <div class="font-medium text-slate-800">{{ $run->gross_sheet2 }}</div>
        </div>
        <div>
            <div class="text-xs text-slate-500">Deductions</div>
            <div class="font-medium text-slate-800">{{ $run->total_deductions }}</div>
        </div>
        <div>
            <div class="text-xs text-slate-500">Net pay</div>
            <div class="font-medium text-slate-800">{{ $run->net_pay }}</div>
        </div>
        <div>
            <div class="text-xs text-slate-500">Employer</div>
            <div class="font-medium text-slate-800">{{ $run->employer_total }}</div>
        </div>
        <div>
            <div class="text-xs text-slate-500">Carried forward</div>
            <div class="font-medium text-slate-800">{{ $run->carried_forward_out }}</div>
        </div>
    </div>
    @endif --}}

    @if ($run && $canRequestUnlock && $run->status === $locked)
        <div class="mb-4 flex flex-wrap items-end gap-2 rounded bg-white p-3 shadow">
            <div class="min-w-64 flex-1">
                <label class="mb-1 block text-xs font-medium text-gray-600">Reason for unlocking pay run</label>
                <input type="text" wire:model="unlockReason" class="w-full rounded border px-3 py-2 text-sm" placeholder="Enter unlock reason">
            </div>
            <button type="button" wire:click="requestUnlock" class="rounded border border-amber-400 px-3 py-2 text-sm text-amber-800">Unlock</button>
        </div>
    @endif

    @if ($run && $canSendBack && $run->status === $approved)
        <div class="mb-4 flex flex-wrap items-end gap-2 rounded bg-white p-3 shadow">
            <div class="min-w-64 flex-1">
                <label class="mb-1 block text-xs font-medium text-gray-600">Reason for sending back</label>
                <input type="text" wire:model="sendBackReason" class="w-full rounded border px-3 py-2 text-sm">
            </div>
            <button type="button" wire:click="sendBack" class="rounded border px-3 py-2 text-sm">Send back</button>
        </div>
    @endif

    <div class="mb-4 overflow-x-auto rounded bg-white shadow">
        @if ($run && $canExport && $run->employees->isNotEmpty())
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-2">
                <div class="text-sm font-medium text-slate-700">Employees</div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="selectAllPayslips" class="rounded border px-2 py-1 text-xs">Select all</button>
                    <button type="button" wire:click="clearPayslipSelection" class="rounded border px-2 py-1 text-xs">Clear</button>
                    <a
                        href="{{ route('payroll.payslips.batch', ['run' => $run, 'ids' => $selectedPayslipIds]) }}"
                        @class([
                            'rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-xs font-medium text-white',
                            'pointer-events-none opacity-40' => $selectedPayslipIds === [],
                        ])
                    >
                        Download selected ({{ count($selectedPayslipIds) }})
                    </a>
                </div>
            </div>
        @endif
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    @if ($canExport)
                        @php
                            $okCount = $run ? $run->employees->where('status', $employeeOk)->count() : 0;
                            $allPayslipsSelected = $okCount > 0 && count($selectedPayslipIds) === $okCount;
                        @endphp
                        <th class="px-3 py-2 w-10">
                            <input
                                type="checkbox"
                                wire:click.prevent="{{ $allPayslipsSelected ? 'clearPayslipSelection' : 'selectAllPayslips' }}"
                                @checked($allPayslipsSelected)
                            />
                        </th>
                    @endif
                    <th class="px-3 py-2">Employee</th>
                    <th class="px-3 py-2">Name</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Error</th>
                    <th class="px-3 py-2">Sheet 1</th>
                    <th class="px-3 py-2">Sheet 2</th>
                    <th class="px-3 py-2">Net</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($employees as $employee)
                    <tr class="border-t {{ $selectedEmployeeId === $employee->id ? 'bg-slate-50' : '' }}" wire:key="pay-run-employee-{{ $employee->id }}">
                        @if ($canExport)
                            <td class="px-3 py-2">
                                @if ($employee->status === $employeeOk)
                                    <input type="checkbox" wire:model.live="selectedPayslipIds" value="{{ $employee->id }}" />
                                @endif
                            </td>
                        @endif
                        <td class="px-3 py-2">
                            <button type="button" wire:click="selectEmployee({{ $employee->id }})" class="font-medium text-[var(--color-erp-accent)] underline">{{ $employee->employee_no }}</button>
                        </td>
                        <td class="px-3 py-2">{{ $employee->name }}</td>
                        <td class="px-3 py-2">{{ $employee->status->value }}</td>
                        <td class="px-3 py-2">{{ $employee->error }}</td>
                        <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($employee->gross_sheet1) }}</td>
                        <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($employee->gross_sheet2) }}</td>
                        <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($employee->net_pay) }}</td>
                        <td class="px-3 py-2">
                            <div class="flex flex-wrap gap-2">
                                @if ($canManage && $openForChange)
                                    <button type="button" wire:click="recalculate({{ $employee->employment_id }})" x-on:click="start()" class="rounded border px-2 py-1 text-xs">Recalculate</button>
                                @endif
                                @if ($canExport && $employee->status === $employeeOk)
                                    <a href="{{ route('payroll.payslips.show', ['run' => $run, 'employee' => $employee, 'view' => 1]) }}" target="_blank" class="rounded border px-2 py-1 text-xs">View payslip</a>
                                    <a href="{{ route('payroll.payslips.show', ['run' => $run, 'employee' => $employee]) }}" class="rounded border px-2 py-1 text-xs">Download</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canExport ? 9 : 8 }}" class="px-3 py-6 text-center text-slate-500">
                            @if ($run === null)
                                No pay run for this month.
                            @elseif (trim($filterEmployeeNo) !== '' || trim($filterCallingName) !== '')
                                No employees match this search.
                            @else
                                No employees in this pay run.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- @if ($run)
    <div class="rounded bg-white p-4 shadow">
        <h2 class="mb-2 text-sm font-semibold text-slate-800">Events</h2>
        @if ($run->events->isEmpty())
            <p class="text-sm text-slate-500">No events yet.</p>
        @else
            <ul class="space-y-1 text-sm text-slate-700">
                @foreach ($run->events as $event)
                    <li>
                        {{ $event->event }}
                        · {{ $event->user?->name }}
                        · {{ $event->created_at?->timezone('Asia/Colombo')->format('Y-m-d H:i') }}
                        @if ($event->note)
                            · {{ $event->note }}
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
    @endif --}}

    @if ($selectedEmployee)
        @php
            $employee = $selectedEmployee;
            $otHours = number_format(((int) $employee->ot_minutes) / 60, 2, '.', '');
            $canSeeHowCalculated = auth()->user()?->hasRole('super-admin') ?? false;
            $canEditLines = $canOverride && $openForChange;
            $lineColspan = (($canSeeHowCalculated && $showHowCalculated) ? 7 : 6) + ($canEditLines ? 1 : 0);
        @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeSalaryDetails">
            <div class="flex max-h-[80vh] w-full max-w-3xl flex-col rounded-lg bg-white shadow-xl">
                <div class="flex items-center justify-between gap-3 border-b px-4 py-3">
                    <div>
                        <h2 class="text-base font-semibold text-slate-800">Salary details</h2>
                        <p class="text-sm text-slate-600">{{ $employee->employee_no }} — {{ $employee->name }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($canSeeHowCalculated)
                            <button
                                type="button"
                                wire:click="toggleHowCalculated"
                                class="rounded border px-2 py-1 text-xs {{ $showHowCalculated ? 'border-[var(--color-erp-accent)] bg-[var(--color-erp-accent)] text-white' : 'text-slate-700' }}"
                            >How calculated</button>
                        @endif
                        @if ($canEditLines)
                            <x-action-icon-button variant="add" wire:click="startOverrideAdd" />
                        @endif
                        <x-action-icon-button variant="close" wire:click="closeSalaryDetails" />
                    </div>
                </div>
                <div
                    class="overflow-y-auto px-4 py-3"
                    x-data
                    x-on:focus-override-form.window="$nextTick(() => { const el = document.getElementById('salary-override-form'); if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); const reason = el.querySelector('[data-override-reason]'); if (reason) reason.focus(); } })"
                >
                    @if ($formError)
                        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                    @endif
                    @if ($notice)
                        <div class="mb-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $notice }}</div>
                    @endif

                    <div class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
                        <span>Expected days {{ $employee->expected_days }}</span>
                        <span>Credited days {{ $employee->credited_days }}</span>
                        <span>No-pay days {{ $employee->nopay_days }}</span>
                        <span>Late minutes {{ $employee->late_minutes_chargeable }}</span>
                        <span>OT hours {{ $otHours }}</span>
                    </div>
                    <table class="min-w-full text-sm">
                        <thead class="erp-thead sticky top-0 z-10 text-left text-xs uppercase tracking-wide">
                            <tr>
                                <th class="py-1 pr-3">Name</th>
                                <th class="py-1 pr-3">Kind</th>
                                <th class="py-1 pr-3">Sheet</th>
                                <th class="py-1 pr-3">Quantity</th>
                                <th class="py-1 pr-3">Rate</th>
                                <th class="py-1 pr-3">Amount</th>
                                @if ($canSeeHowCalculated && $showHowCalculated)
                                    <th class="py-1 pr-3">How calculated</th>
                                @endif
                                @if ($canEditLines)
                                    <th class="py-1 pr-3 text-right">Edit</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($employee->lines as $line)
                                @php
                                    $lineEditable = $canEditLines && \Modules\Payroll\Calculator\PayCalculator::allowsOverride($line->code);
                                @endphp
                                <tr class="border-t">
                                    <td class="py-1 pr-3">{{ $line->payComponent?->name ?: $line->code }}</td>
                                    <td class="py-1 pr-3">{{ $line->kind->value }}</td>
                                    <td class="py-1 pr-3">{{ $line->sheet }}</td>
                                    <td class="py-1 pr-3">{{ $line->quantity }}</td>
                                    <td class="py-1 pr-3">{{ \App\Support\MoneyDisplay::format($line->rate) }}</td>
                                    @php
                                        $pendingOverride = $pendingOverrides->get((string) $line->code);
                                        $editedState = $pendingOverride ? 'pending' : ($line->is_override ? 'edited' : null);
                                    @endphp
                                    <td class="py-1 pr-3">
                                        <div
                                            @if ($editedState)
                                                data-edited-amount="{{ $editedState }}"
                                                class="inline-block rounded border border-amber-300 bg-amber-100 px-1.5 py-0.5"
                                            @endif
                                        >
                                            @if ($lineEditable)
                                                <button
                                                    type="button"
                                                    wire:click="fillOverrideFromLine('{{ $line->code }}', '{{ $line->amount }}')"
                                                    class="cell-editable rounded px-1 text-left font-medium text-[var(--color-erp-accent)] underline"
                                                    title="Edit amount"
                                                >{{ \App\Support\MoneyDisplay::format($line->amount) }}</button>
                                            @else
                                                {{ \App\Support\MoneyDisplay::format($line->amount) }}
                                            @endif
                                            @if ($pendingOverride)
                                                <div class="text-xs font-medium text-amber-900" title="{{ $pendingOverride->reason }}">Pending approval: {{ \App\Support\MoneyDisplay::format($pendingOverride->amount) }}</div>
                                            @elseif ($line->is_override)
                                                <div class="px-1 text-xs font-medium text-amber-900"></div>
                                            @endif
                                        </div>
                                    </td>
                                    @if ($canSeeHowCalculated && $showHowCalculated)
                                        <td class="py-1 pr-3 text-slate-600">{{ $explainer->explain($employee, $line) }}</td>
                                    @endif
                                    @if ($canEditLines)
                                        <td class="py-1 pr-3 text-right">
                                            @if ($lineEditable)
                                                <button
                                                    type="button"
                                                    wire:click="fillOverrideFromLine('{{ $line->code }}', '{{ $line->amount }}')"
                                                    class="rounded border border-sky-500 px-2 py-0.5 text-xs font-medium text-sky-600 hover:bg-sky-50"
                                                >Edit</button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $lineColspan }}" class="py-2 text-slate-500">No lines.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    @if ($canEditLines)
                        <div id="salary-override-form" class="mt-4 rounded border border-slate-200 p-3">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <h3 class="text-sm font-semibold text-slate-800">Add or edit override</h3>
                                <x-action-icon-button variant="add" wire:click="startOverrideAdd" />
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Component</label>
                                    <select wire:model="overrideCode" class="w-full rounded border px-3 py-2 text-sm">
                                        <option value="">Choose a component</option>
                                        @foreach ($components as $component)
                                            <option value="{{ $component->code }}">{{ $component->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                                    <input type="text" wire:model="overrideAmount" class="w-full rounded border px-3 py-2 text-sm">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                                    <input type="text" data-override-reason wire:model="overrideReason" class="w-full rounded border px-3 py-2 text-sm" placeholder="Enter a reason">
                                </div>
                            </div>
                            <div class="mt-3 flex justify-end">
                                <button type="button" wire:click="setOverride" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Submit for approval</button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
