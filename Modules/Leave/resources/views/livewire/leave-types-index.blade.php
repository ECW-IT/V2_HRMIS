<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Leave types</h1>
        </div>
        @if ($canManage)
            <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New leave type</button>
        @endif
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Name</th>
                    @if ($canManage)
                        <th class="px-3 py-2 text-right">Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($types as $type)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $type->name }}</td>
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
                    <tr><td colspan="{{ $canManage ? 2 : 1 }}" class="px-3 py-6 text-center text-slate-500">No leave types yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm && $canManage)
        <div class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-black/40 p-6">
            <div class="relative mt-10 w-full max-w-md rounded bg-white p-5 shadow-xl">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <h2 class="text-base font-semibold text-slate-800">{{ $editingId ? 'Edit leave type' : 'Add leave type' }}</h2>
                    <x-action-icon-button variant="close" wire:click="$set('showForm', false)" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Leave type name</label>
                    <input type="text" wire:model="name" class="w-full rounded border px-3 py-2 text-sm">
                    @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="$set('showForm', false)" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        </div>
    @endif
</div>
