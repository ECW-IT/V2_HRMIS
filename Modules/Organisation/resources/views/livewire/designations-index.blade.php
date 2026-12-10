<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Designations</h1>
            <p class="text-sm text-slate-500">Designations used on employee assignments.</p>
        </div>
        @can('org.manage')
            <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">
                New designation
            </button>
        @endcan
    </div>

    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search designations" class="mb-3 w-full max-w-sm rounded border border-slate-300 px-3 py-2 text-sm">

    <div class="overflow-hidden rounded border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="erp-thead text-xs uppercase">
                <tr>
                    <th class="px-3 py-2">Name</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Employees</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($designations as $designation)
                    <tr class="border-t">
                        <td class="px-3 py-2">{{ $designation->name }}</td>
                        <td class="px-3 py-2">{{ $designation->is_active ? 'Active' : 'Inactive' }}</td>
                        <td class="px-3 py-2">
                            <button type="button" wire:click="openEmployees({{ $designation->id }})"
                                class="text-sm font-medium text-blue-600 hover:underline">
                                {{ (int) $designation->employees_count }}
                            </button>
                        </td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            @can('org.manage')
                                <div class="inline-flex items-center gap-1.5">
                                    <x-action-icon-button variant="edit" wire:click="openEdit({{ $designation->id }})" />
                                    @if ($designation->is_active)
                                        <x-action-icon-button variant="deactivate" wire:click="toggleActive({{ $designation->id }})" />
                                    @else
                                        <x-action-icon-button variant="activate" wire:click="toggleActive({{ $designation->id }})" />
                                    @endif
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-6 text-center text-slate-500">No designations found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('organisation::partials.employees-modal')

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-lg rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">{{ $editingId ? 'Edit designation' : 'New designation' }}</h2>
                <div class="mt-3 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Code</label>
                        <input type="text" wire:model="code" class="w-full rounded border px-3 py-2 text-sm">
                        @error('code') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Name</label>
                        <input type="text" wire:model="name" class="w-full rounded border px-3 py-2 text-sm">
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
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
