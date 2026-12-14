<div class="emp-edit-form w-full px-4 py-4">
    <div class="sticky top-0 z-20 mb-3 flex flex-wrap items-center justify-between gap-3 rounded border border-slate-300 bg-white px-4 py-3 shadow-sm">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold text-slate-800">Edit employee</h1>
            <p class="mt-0.5 text-sm text-slate-600">
                <a href="{{ route('employees.show', $employment) }}" class="font-mono font-medium text-[var(--color-erp-accent)] hover:underline">
                    {{ $employment->employee_no }}
                </a>
                <span class="text-slate-400">·</span>
                <a href="{{ route('employees.show', $employment) }}" class="hover:text-[var(--color-erp-accent)] hover:underline">
                    {{ $employment->person->calling_name ?: $employment->person->name_with_initials }}
                </a>
            </p>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <a href="{{ route('employees.show', $employment) }}"
                class="rounded border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                Employee page
            </a>
            <a href="{{ route('employees.index') }}"
                class="rounded border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                Back to list
            </a>
            <button type="button" wire:click="saveEditForm" wire:loading.attr="disabled" wire:target="saveEditForm,confirmSaveForApproval"
                class="rounded bg-[var(--color-erp-accent)] px-5 py-2 text-sm font-medium text-white hover:bg-[var(--color-erp-cyan)] disabled:opacity-50">
                Update
            </button>
        </div>
    </div>

    @if($editSaveError !== '')
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $editSaveError }}</div>
    @endif
    @if($editSaveMessage !== '')
        <div class="mb-3 rounded border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-700">{{ $editSaveMessage }}</div>
    @endif

    <div class="emp-edit-panel space-y-3">
        <livewire:corehr.tabs.personal
            :employment="$employment"
            :defer-related-saves="true"
            :profile-sheet="true"
            :key="'edit-personal-'.$employment->id"
        />

        <livewire:corehr.tabs.edit-employment-step
            :employment="$employment"
            :unified-approval-save="true"
            :profile-sheet="true"
            :key="'edit-employment-'.$employment->id"
        />

        @can('compensation.view')
            <livewire:payroll.employee-compensation-panel
                :employment="$employment"
                :profile-sheet="true"
                :key="'edit-pay-'.$employment->id"
            />
        @else
            <section class="profile-section">
                <h3 class="profile-section-title">Salary details</h3>
                <p class="bg-white px-3 py-2 text-sm text-amber-900">No permission to view compensation.</p>
            </section>
        @endcan

        @can('employee.bank.view')
            <section class="profile-section">
                <h3 class="profile-section-title">Bank details</h3>
                <div class="bg-white p-3">
                    <livewire:corehr.tabs.bank :employment="$employment" :key="'edit-bank-'.$employment->id" />
                </div>
            </section>
        @endcan
    </div>

    <div class="mt-4 flex justify-end gap-2 rounded border border-slate-300 bg-white px-4 py-3">
        <a href="{{ route('employees.index') }}"
            class="rounded border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
            Back to list
        </a>
        <button type="button" wire:click="saveEditForm" wire:loading.attr="disabled" wire:target="saveEditForm,confirmSaveForApproval"
            class="rounded bg-[var(--color-erp-accent)] px-6 py-2 text-sm font-medium text-white hover:bg-[var(--color-erp-cyan)] disabled:opacity-50">
            Update
        </button>
    </div>

    @if($showApprovalModal)
        <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" wire:click.self="closeApprovalModal">
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h3 class="text-base font-semibold text-slate-800">Send for approval</h3>
                <p class="mt-1 text-xs text-slate-500">Enter effective date and reason for this change.</p>

                <div class="mt-3 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Effective date <span class="text-red-500">*</span></label>
                        <input type="date" wire:model="approvalEffectiveDate"
                            class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('approvalEffectiveDate') border-red-400 @enderror">
                        @error('approvalEffectiveDate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Reason <span class="text-red-500">*</span></label>
                        <textarea wire:model="approvalReason" rows="3" maxlength="255"
                            class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('approvalReason') border-red-400 @enderror"
                            placeholder="Why is this change needed?"></textarea>
                        @error('approvalReason') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeApprovalModal" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button" wire:click="confirmSaveForApproval" wire:loading.attr="disabled" wire:target="confirmSaveForApproval"
                        class="rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        Save for approval
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($showExitFromFlags)
        <div class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-black/40 p-6" wire:key="exit-from-flags-dialog">
            <div class="popup mt-10 w-full max-w-2xl bg-white p-5 shadow-xl">
                @if($exitFromFlagsMessage !== '')
                    <p class="mb-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $exitFromFlagsMessage }}</p>
                @endif
                <livewire:corehr.actions.exit-employment :employment="$employment" :key="'edit-exit-'.$employment->id" />
            </div>
        </div>
    @endif
</div>
