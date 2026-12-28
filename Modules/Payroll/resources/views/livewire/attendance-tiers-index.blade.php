<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Attendance allowance tiers</h1>
        </div>
        @if ($canConfigure)
            <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New tier</button>
        @endif
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Code</th>
                    <th class="px-3 py-2">Name</th>
                    <th class="px-3 py-2">Base</th>
                    <th class="px-3 py-2">Per day</th>
                    <th class="px-3 py-2">Max absent days</th>
                    <th class="px-3 py-2">From</th>
                    @if ($canConfigure)
                        <th class="px-3 py-2 text-right">Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($tiers as $tier)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $tier->code }}</td>
                        <td class="px-3 py-2">{{ $tier->name }}</td>
                        <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($tier->base_amount) }}</td>
                        <td class="px-3 py-2">{{ \App\Support\MoneyDisplay::format($tier->per_day_rate) }}</td>
                        <td class="px-3 py-2">{{ $tier->max_absent_days }}</td>
                        <td class="px-3 py-2">{{ $tier->effective_from->toDateString() }}</td>
                        @if ($canConfigure)
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <x-action-icon-button variant="edit" wire:click="openEdit({{ $tier->id }})" />
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $canConfigure ? 7 : 6 }}" class="px-3 py-6 text-center text-slate-500">No tiers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-lg rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">
                    {{ $editingId !== null ? 'Edit tier ('.$code.')' : 'New tier' }}
                </h2>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Name</label>
                        <input type="text" wire:model="name" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Base amount</label>
                        <input type="text" wire:model="base_amount" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Per day rate</label>
                        <input type="text" wire:model="per_day_rate" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Max absent days</label>
                        <input type="text" wire:model="max_absent_days" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    @if ($editingId === null)
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Effective from</label>
                            <input type="date" wire:model="effective_from" class="w-full rounded border px-3 py-2 text-sm">
                        </div>
                    @endif
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        </div>
    @endif
</div>
