<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Leave types</h1>
            <p class="text-sm text-slate-500">Codes used when leave is requested. Deactivate a type instead of deleting it. Half day on a type unlocks morning and evening leave modes on requests.</p>
        </div>
        @if ($canManage)
            <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New leave type</button>
        @endif
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Code</th>
                    <th class="px-3 py-2">Name</th>
                    <th class="px-3 py-2">Credited</th>
                    <th class="px-3 py-2">Half day</th>
                    <th class="px-3 py-2">Enforce balance</th>
                    <th class="px-3 py-2">Active</th>
                    @if ($canManage)
                        <th class="px-3 py-2"></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($types as $type)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $type->code }}</td>
                        <td class="px-3 py-2">{{ $type->name }}</td>
                        <td class="px-3 py-2">{{ $type->counts_as_credited ? 'Yes' : 'No' }}</td>
                        <td class="px-3 py-2">{{ $type->allows_half_day ? 'Yes' : 'No' }}</td>
                        <td class="px-3 py-2">{{ $type->enforce_balance ? 'Yes' : 'No' }}</td>
                        <td class="px-3 py-2">{{ $type->is_active ? 'Yes' : 'No' }}</td>
                        @if ($canManage)
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <x-action-icon-button variant="edit" wire:click="edit({{ $type->id }})" />
                                @if ($type->is_active)
                                    <x-action-icon-button variant="deactivate" wire:click="deactivate({{ $type->id }})" />
                                @else
                                    <x-action-icon-button variant="activate" wire:click="activate({{ $type->id }})" />
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-6 text-center text-slate-500">No leave types yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm && $canManage)
        <div class="mt-4 rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-base font-medium text-slate-800">{{ $editingId ? 'Edit leave type' : 'Add leave type' }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Code</label>
                    <input type="text" wire:model="code" class="w-full rounded border px-3 py-2 text-sm">
                    @error('code') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Name</label>
                    <input type="text" wire:model="name" class="w-full rounded border px-3 py-2 text-sm">
                    @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
            <label class="mt-3 flex items-start gap-2 text-sm text-slate-700">
                <input type="checkbox" wire:model="countsAsCredited" class="mt-1 rounded border-slate-300">
                <span>
                    <span class="font-medium">Counts as credited</span>
                    <span class="mt-1 block text-slate-500">On: a day on this leave is paid like a worked day. Off: it is an approved day off and is not paid.</span>
                </span>
            </label>
            <label class="mt-3 flex items-start gap-2 text-sm text-slate-700">
                <input type="checkbox" wire:model="allowsHalfDay" class="mt-1 rounded border-slate-300">
                <span>
                    <span class="font-medium">Allows half day</span>
                    <span class="mt-1 block text-slate-500">On: leave requests can use half day morning or half day evening modes. Off: full day only.</span>
                </span>
            </label>
            <div class="mt-3 flex flex-wrap gap-4 text-sm text-slate-700">
                <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="enforceBalance" class="rounded border-slate-300"> Enforce balance</label>
                <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="requiresDocument" class="rounded border-slate-300"> Requires document</label>
                <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="isActive" class="rounded border-slate-300"> Active</label>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="$set('showForm', false)" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
            </div>
        </div>
    @endif
</div>
