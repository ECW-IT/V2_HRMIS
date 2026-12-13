<div class="p-4">
    @if ($formError && ! $showForm)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Pay rates</h1>
            <p class="text-sm text-slate-500">Company amounts for pay components such as hostel and meals. Applied to every employee who has that option. Deactivate instead of deleting.</p>
        </div>
        @if ($canManage)
            <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New pay rate</button>
        @endif
    </div>

    <div class="mb-3 max-w-xs">
        <label class="mb-1 block text-xs font-medium text-gray-600">Status</label>
        <select wire:model.live="filterStatus" class="w-full rounded border px-2 py-1.5 text-sm">
            <option value="ACTIVE">Active</option>
            <option value="INACTIVE">Inactive</option>
            <option value="">All</option>
        </select>
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">No.</th>
                    <th class="px-3 py-2">Component</th>
                    <th class="px-3 py-2">Amount</th>
                    <th class="px-3 py-2">Effective from</th>
                    <th class="px-3 py-2">Effective to</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Remark</th>
                    @if ($canManage)
                        <th class="px-3 py-2"></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($rates as $rate)
                    <tr class="border-t" wire:key="pay-rate-{{ $rate->id }}">
                        <td class="px-3 py-2">{{ $loop->iteration }}</td>
                        <td class="px-3 py-2">{{ $rate->payComponent?->code }} · {{ $rate->payComponent?->name }}</td>
                        <td class="px-3 py-2 font-medium">{{ $rate->amount }}</td>
                        <td class="px-3 py-2">{{ $rate->effective_from?->format('Y-m') }}</td>
                        <td class="px-3 py-2">{{ $rate->effective_to?->format('Y-m') ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $rate->status->value }}</td>
                        <td class="px-3 py-2">{{ $rate->remark ?? '—' }}</td>
                        @if ($canManage)
                            <td class="px-3 py-2">
                                <div class="flex flex-wrap items-center justify-end gap-1">
                                    <x-action-icon-button variant="edit" label="Edit" wire:click="openEdit({{ $rate->id }})" />
                                    @if ($rate->status->value === 'ACTIVE')
                                        <x-action-icon-button variant="cancel" label="Deactivate" wire:click="deactivate({{ $rate->id }})" wire:confirm="Deactivate this pay rate?" />
                                    @endif
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canManage ? 8 : 7 }}" class="px-3 py-6 text-center text-slate-500">No pay rates yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-slate-800">{{ $editingId ? 'Edit pay rate' : 'New pay rate' }}</h2>
                        <p class="mt-1 text-sm text-slate-500">Set the company amount for a pay component. It applies to all employees with that option.</p>
                    </div>
                    <x-action-icon-button variant="close" label="Close" wire:click="closeForm" />
                </div>

                @if ($formError)
                    <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Pay component</label>
                        <x-searchable-select
                            model="pay_component_id"
                            :value="$pay_component_id"
                            :options="$componentOptions"
                            empty-label="Select component"
                            aria-label="Pay component"
                            search-placeholder="Search component"
                            input-class="w-full rounded border px-3 py-2 text-sm"
                            :disabled="$editingId !== null"
                        />
                        @error('pay_component_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                        <input type="text" wire:model="amount" class="w-full rounded border px-3 py-2 text-sm">
                        @error('amount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Effective from</label>
                        <input type="month" wire:model="effective_from" @disabled($editingId !== null) class="w-full rounded border px-3 py-2 text-sm disabled:bg-slate-100">
                        @error('effective_from') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Remark</label>
                        <input type="text" wire:model="remark" class="w-full rounded border px-3 py-2 text-sm" maxlength="255">
                        @error('remark') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        </div>
    @endif
</div>
