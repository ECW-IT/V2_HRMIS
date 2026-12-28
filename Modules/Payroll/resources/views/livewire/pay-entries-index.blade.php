<div class="p-4">
    @if ($formError && ! $showForm)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Pay entries</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="downloadTemplate" wire:loading.attr="disabled" wire:target="downloadTemplate"
                class="rounded border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50">
                Download template
            </button>
            @if ($canManage)
                <button type="button" wire:click="openUpload"
                    class="rounded border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Upload Excel
                </button>
                <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New entry</button>
            @endif
        </div>
    </div>

    <div class="mb-3 max-w-xs">
        <label class="mb-1 block text-xs font-medium text-gray-600">Pay period</label>
        <select wire:model.live="payPeriodId" class="w-full rounded border px-2 py-1.5 text-sm">
            <option value="">All periods</option>
            @foreach ($periods as $period)
                <option value="{{ $period->id }}">{{ $period->year }}-{{ str_pad((string) $period->month, 2, '0', STR_PAD_LEFT) }}</option>
            @endforeach
        </select>
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Employee</th>
                    <th class="px-3 py-2">Component</th>
                    <th class="px-3 py-2">Quantity</th>
                    <th class="px-3 py-2">Amount</th>
                    <th class="px-3 py-2">Reason</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($entries as $entry)
                    <tr class="border-t">
                        <td class="px-3 py-2">{{ $entry->employment?->employee_no }}</td>
                        <td class="px-3 py-2 font-medium">{{ $entry->payComponent?->name }}</td>
                        <td class="px-3 py-2">{{ $entry->quantity }}</td>
                        <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($entry->amount) }}</td>
                        <td class="px-3 py-2">{{ $entry->note ?: '—' }}</td>
                        <td class="px-3 py-2">{{ $entry->status->value }}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            @if ($canManage && $entry->status === $active)
                                <div class="inline-flex items-center gap-1.5">
                                    <x-action-icon-button variant="edit" wire:click="openEdit({{ $entry->id }})" />
                                    <x-action-icon-button variant="cancel" wire:click="cancel({{ $entry->id }})" />
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-6 text-center text-slate-500">No pay entries yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeForm">
            <div class="w-full max-w-2xl rounded bg-white p-4 shadow-lg">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-800">
                        {{ $editingEntryId ? 'Edit pay entry' : 'New pay entry' }}
                    </h2>
                    <x-action-icon-button variant="close" wire:click="closeForm" />
                </div>
            @if ($formError)
                <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Pay period</label>
                    <select wire:model="payPeriodId" class="w-full rounded border px-3 py-2 text-sm" @disabled($editingEntryId !== null)>
                        <option value="">Choose a period</option>
                        @foreach ($periods as $period)
                            <option value="{{ $period->id }}">{{ $period->year }}-{{ str_pad((string) $period->month, 2, '0', STR_PAD_LEFT) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Employee</label>
                    @if ($editingEntryId !== null)
                        @php
                            $selectedEmployment = $employments->firstWhere('id', (int) $employmentId);
                        @endphp
                        <input type="text" value="{{ $selectedEmployment ? $selectedEmployment->employee_no.' — '.($selectedEmployment->person?->displayCallingName() ?? '') : '' }}" readonly
                            class="w-full rounded border bg-slate-100 px-3 py-2 text-sm text-slate-700">
                    @else
                        <x-searchable-select
                            model="employmentId"
                            :value="$employmentId"
                            :options="$employeeOptions"
                            empty-label="Choose an employee"
                            aria-label="Employee number or name"
                            search-placeholder="Search employee number or calling name"
                            input-class="w-full rounded border px-3 py-2 text-sm"
                        />
                    @endif
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Component</label>
                    <select
                        wire:model.live="component_code"
                        class="w-full rounded border px-3 py-2 text-sm"
                        aria-label="Pay component"
                        @disabled($editingEntryId !== null)
                    >
                        <option value="">Choose a component</option>
                        @foreach ($components as $component)
                            <option value="{{ $component->code }}">{{ $component->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Quantity</label>
                    <input type="text" wire:model="quantity" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                    <input type="text" wire:model="amount" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Reference</label>
                    <input type="text" wire:model="reference" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                    <input type="text" wire:model="note" maxlength="255" class="w-full rounded border px-3 py-2 text-sm"
                        placeholder="Why this amount or change">
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">
                    {{ $editingEntryId ? 'Update' : 'Save' }}
                </button>
            </div>
            </div>
        </div>
    @endif

    @if ($showUpload)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeUpload">
            <div class="w-full max-w-2xl rounded bg-white p-4 shadow-lg">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-800">Upload pay entries</h3>
                    <x-action-icon-button variant="close" wire:click="closeUpload" />
                </div>
                {{-- <p class="mb-3 text-xs text-gray-600">
                    Use the template columns Emp no, Name and Amount. Emp no is required and used to match employees.
                    Name is optional and ignored when matching. The pay period and component you choose here apply to every row.
                </p> --}}
                <div class="mb-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600" for="uploadPeriodId">Pay period</label>
                    <select id="uploadPeriodId" wire:model="uploadPeriodId" class="w-full rounded border px-3 py-1.5 text-sm">
                        <option value="">Choose a period</option>
                        @foreach ($periods as $period)
                            <option value="{{ $period->id }}">{{ $period->year }}-{{ str_pad((string) $period->month, 2, '0', STR_PAD_LEFT) }}</option>
                        @endforeach
                    </select>
                    @error('uploadPeriodId')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <div class="mb-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600" for="uploadComponentCode">Component</label>
                    <select id="uploadComponentCode" wire:model="uploadComponentCode" class="w-full rounded border px-3 py-1.5 text-sm">
                        <option value="">Choose a component</option>
                        @foreach ($components as $component)
                            <option value="{{ $component->code }}">{{ $component->name }}</option>
                        @endforeach
                    </select>
                    @error('uploadComponentCode')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <div class="mb-3">
                    <input type="file" wire:model="uploadFile" accept=".xlsx,.xls"
                        class="block w-full text-sm text-gray-700" />
                    @error('uploadFile')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                    <div wire:loading wire:target="uploadFile" class="mt-1 text-xs text-gray-500">Reading file…</div>
                </div>
                @if ($uploadPreview !== [])
                    <div class="mb-3">
                        <p class="mb-1 text-xs font-medium text-gray-600">
                            Preview — rows with amount ({{ count($uploadPreview) }})
                        </p>
                        <div class="max-h-56 overflow-y-auto overflow-x-auto rounded border border-slate-200"
                            style="scrollbar-gutter: stable;">
                            <table class="min-w-full text-sm">
                                <thead class="erp-thead sticky top-0 z-10 text-left text-xs uppercase tracking-wide">
                                    <tr>
                                        <th class="px-3 py-2">Emp no</th>
                                        <th class="px-3 py-2">Name</th>
                                        <th class="px-3 py-2 text-right">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($uploadPreview as $row)
                                        <tr class="border-t">
                                            <td class="px-3 py-1.5">{{ $row['employee_no'] }}</td>
                                            <td class="px-3 py-1.5">{{ $row['name'] ?? '—' }}</td>
                                            <td class="px-3 py-1.5 text-right">{{ \App\Support\MoneyDisplay::format($row['amount']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @elseif ($uploadFile)
                    <div wire:loading.remove wire:target="uploadFile" class="mb-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                        No rows with an amount found in the file.
                    </div>
                @endif
                @if ($importMessage !== '')
                    <div class="mb-3 rounded bg-green-50 px-3 py-2 text-sm text-green-700">{{ $importMessage }}</div>
                @endif
                @if ($importErrors !== [])
                    <div class="mb-3 max-h-64 overflow-y-auto rounded bg-red-50 px-3 py-2 text-sm text-red-700">
                        <ul class="list-disc space-y-1 pl-4">
                            @foreach ($importErrors as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="closeUpload"
                        class="rounded border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button" wire:click="submitUpload" wire:loading.attr="disabled" wire:target="submitUpload"
                        class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90 disabled:opacity-50"
                        @disabled($uploadPreview === [])>
                        Upload
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
