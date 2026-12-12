<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Companies</h1>
            <p class="text-sm text-slate-500">Maintain company master data for employee numbering and statutory numbers.</p>
        </div>
        @can('org.manage')
            <button
                type="button"
                wire:click="openCreate"
                class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
            >
                New company
            </button>
        @endcan
    </div>

    @error('deactivate')
        <div class="mb-3 flex items-start justify-between gap-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
            <p class="min-w-0">{{ $message }}</p>
            <button type="button" wire:click="dismissError('deactivate')" class="shrink-0 text-red-500 hover:text-red-700" aria-label="Close">×</button>
        </div>
    @enderror

    <input
        type="search"
        wire:model.live.debounce.300ms="search"
        placeholder="Search companies"
        class="mb-3 w-full max-w-sm rounded border border-slate-300 px-3 py-2 text-sm"
    >

    <div class="overflow-hidden rounded border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="erp-thead text-xs uppercase">
                <tr>
                    <th class="px-3 py-2">Code</th>
                    <th class="px-3 py-2">Name</th>
                    <th class="px-3 py-2">Address</th>
                    <th class="px-3 py-2">Prefix</th>
                   
                    <th class="px-3 py-2">EPF</th>
                  
                    <th class="px-3 py-2">Employees</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($companies as $company)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $company->code }}</td>
                        <td class="px-3 py-2">{{ $company->name }}</td>
                        <td class="px-3 py-2">{{ $company->address ?: '—' }}</td>
                        <td class="px-3 py-2">{{ $company->employee_no_prefix }}</td>
                       
                        <td class="px-3 py-2">{{ $company->epf_employer_no ?: '—' }}</td>
                       
                        
                        <td class="px-3 py-2">
                            <button type="button" wire:click="openEmployees({{ $company->id }})"
                                class="text-sm font-medium text-blue-600 hover:underline">
                                {{ (int) $company->employees_count }}
                            </button>
                        </td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            @can('org.manage')
                                <div class="inline-flex items-center gap-1.5">
                                    <x-action-icon-button variant="edit" wire:click="openEdit({{ $company->id }})" />
                                    @if ($company->is_active)
                                        <x-action-icon-button variant="deactivate" wire:click="toggleActive({{ $company->id }})" />
                                    @else
                                        <x-action-icon-button variant="activate" wire:click="toggleActive({{ $company->id }})" />
                                    @endif
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="px-3 py-6 text-center text-slate-500">No companies found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('organisation::partials.employees-modal')

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-lg rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">{{ $editingId ? 'Edit company' : 'New company' }}</h2>

                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Code</label>
                        <input type="text" wire:model="formCode" class="w-full rounded border px-3 py-2 text-sm">
                        @error('formCode') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Name</label>
                        <input type="text" wire:model="formName" class="w-full rounded border px-3 py-2 text-sm">
                        @error('formName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-slate-600">Address</label>
                        <input type="text" wire:model="formAddress" class="w-full rounded border px-3 py-2 text-sm">
                        @error('formAddress') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Employee no. prefix</label>
                        <input type="text" wire:model="formPrefix" class="w-full rounded border px-3 py-2 text-sm">
                        @error('formPrefix') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Padding</label>
                        <input type="number" wire:model="formPadding" min="1" max="10" class="w-full rounded border px-3 py-2 text-sm">
                        @error('formPadding') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    @if ($editingId)
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-slate-600">Next employee number</label>
                            <input type="text" value="{{ $formNextSeq }}" disabled class="w-full rounded border bg-slate-50 px-3 py-2 text-sm text-slate-500">
                        </div>
                    @endif
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">EPF employer no.</label>
                        <input type="text" wire:model="formEpf" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">ETF employer no.</label>
                        <input type="text" wire:model="formEtf" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-slate-600">TIN</label>
                        <input type="text" wire:model="formTin" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                        <input type="checkbox" wire:model="formIsActive">
                        Active
                    </label>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        </div>
    @endif
</div>
