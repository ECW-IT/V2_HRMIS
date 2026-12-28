<div class="emp-edit-form w-full px-4 py-4" x-data="employeeEditConfirm({
    panels: @js($editPreviewPanels),
    years: @js(array_map('strval', $years)),
    months: @js(collect($months)->map(fn ($name, $number) => ['id' => (string) $number, 'name' => $name])->values()),
    defaultYear: @js($defaultApprovalYear),
    defaultMonth: @js($defaultApprovalMonth),
})">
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
            <a href="{{ \Modules\CoreHr\Livewire\EmployeesIndex::listUrl() }}"
                class="rounded border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                Back to list
            </a>
            <button type="button" x-on:click="openEditConfirm()" x-bind:disabled="previewBusy" wire:loading.attr="disabled" wire:target="saveEditForm,showCollectedEditPreview,confirmSaveForApproval"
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

    <div class="emp-edit-panel flex flex-col gap-3">
        {{-- Target must exist before Personal mounts; order-last keeps it after salary/bank. --}}
        <div id="employee-related-sections" class="order-last space-y-3"></div>

        <div class="order-1">
            <livewire:corehr.tabs.personal
                :employment="$employment"
                :defer-related-saves="true"
                :profile-sheet="true"
                :related-sections-at-end="true"
                :key="'edit-personal-'.$employment->id"
            />
        </div>

        <div class="order-2">
            <livewire:corehr.tabs.edit-employment-step
                :employment="$employment"
                :unified-approval-save="true"
                :profile-sheet="true"
                :key="'edit-employment-'.$employment->id"
            />
        </div>

        <div class="order-3">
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
        </div>

        @can('employee.bank.view')
            <div class="order-4">
                <section class="profile-section">
                    <h3 class="profile-section-title">Bank details</h3>
                    <div class="bg-white p-3">
                        <livewire:corehr.tabs.bank :employment="$employment" :lazy="false" :key="'edit-bank-'.$employment->id" />
                    </div>
                </section>
            </div>
        @endcan
    </div>

    <div class="mt-4 flex justify-end gap-2 rounded border border-slate-300 bg-white px-4 py-3">
        <a href="{{ \Modules\CoreHr\Livewire\EmployeesIndex::listUrl() }}"
            class="rounded border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
            Back to list
        </a>
        <button type="button" x-on:click="openEditConfirm()" x-bind:disabled="previewBusy" wire:loading.attr="disabled" wire:target="saveEditForm,showCollectedEditPreview,confirmSaveForApproval"
            class="rounded bg-[var(--color-erp-accent)] px-6 py-2 text-sm font-medium text-white hover:bg-[var(--color-erp-cyan)] disabled:opacity-50">
            Update
        </button>
    </div>

    <div
        x-cloak
        x-show="editConfirmOpen"
        class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4"
        x-on:click.self="closeEditConfirm()"
    >
        <div class="w-full max-w-2xl rounded-lg bg-white p-4 shadow-xl">
            <h3 class="text-base font-semibold text-slate-800">Confirm edit</h3>
            <p class="mt-1 text-sm text-slate-600">Are you sure?</p>
            <p class="mt-3 text-sm text-slate-600" x-show="!previewReady">Checking changes…</p>
            <p class="mt-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900" x-show="previewReady && previewRows.length === 0">Nothing was changed.</p>
            <div class="mt-3 max-h-96 overflow-auto rounded border border-slate-200" x-show="previewReady && previewRows.length > 0">
                <table class="w-full table-compact text-sm">
                    <thead class="erp-thead border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Field</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Old value</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">New value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="row in previewRows" :key="(row.field || row.label) + '-' + row.old + '-' + row.new">
                            <tr class="border-t border-slate-100">
                                <td class="px-3 py-1.5 font-medium text-slate-700" x-text="row.label"></td>
                                <td class="px-3 py-1.5 text-slate-600" x-text="row.old"></td>
                                <td class="px-3 py-1.5 text-slate-900" x-text="row.new"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="mt-3 space-y-3" x-show="previewReady">
                <div class="grid grid-cols-2 gap-3" x-show="needsEffectiveDate">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600" for="editConfirmYear">Year</label>
                        <select id="editConfirmYear" x-model="approvalEffectiveYear"
                            class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500">
                            <template x-for="yearOption in years" :key="yearOption">
                                <option :value="yearOption" x-text="yearOption"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600" for="editConfirmMonth">Month</label>
                        <select id="editConfirmMonth" x-model="approvalEffectiveMonth"
                            class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500">
                            <template x-for="monthOption in months" :key="monthOption.id">
                                <option :value="monthOption.id" x-text="monthOption.name"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600" for="editConfirmReason">Reason <span class="text-red-500">*</span></label>
                    <textarea id="editConfirmReason" x-model="approvalReason" rows="2" maxlength="255"
                        class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500"
                        placeholder="Why is this change needed?"></textarea>
                    <p class="mt-1 text-xs text-red-600" x-show="confirmError !== ''" x-text="confirmError"></p>
                </div>
            </div>

            <div class="mt-4 flex justify-end gap-2" x-show="previewReady">
                <button type="button" x-on:click="closeEditConfirm()" class="rounded border px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    No
                </button>
                <button type="button" x-on:click="confirmEdit()" x-bind:disabled="previewBusy || previewRows.length === 0"
                    class="rounded bg-blue-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                    Yes
                </button>
            </div>
        </div>
    </div>

    @if($showApprovalModal)
        <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" wire:click.self="closeApprovalModal" x-on:click.self="closeEditConfirm()">
            <div class="w-full max-w-2xl rounded-lg bg-white p-4 shadow-xl">
                <h3 class="text-base font-semibold text-slate-800">Confirm edit</h3>
                <p class="mt-1 text-sm text-slate-600">Are you sure?</p>

                @if($previewPending)
                    <p class="mt-3 text-sm text-slate-600">Checking changes…</p>
                @elseif($changeRows === [])
                    <p class="mt-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">Nothing was changed.</p>
                @else
                    <div class="mt-3 max-h-96 overflow-auto rounded border border-slate-200">
                        <table class="w-full table-compact text-sm">
                            <thead class="erp-thead border-b">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Field</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Old value</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">New value</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($changeRows as $row)
                                    <tr class="border-t border-slate-100">
                                        <td class="px-3 py-1.5 font-medium text-slate-700">{{ $row['label'] }}</td>
                                        <td class="px-3 py-1.5 text-slate-600">{{ \App\Support\MoneyDisplay::field($row['label'], $row['old']) }}</td>
                                        <td class="px-3 py-1.5 text-slate-900">{{ \App\Support\MoneyDisplay::field($row['label'], $row['new']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if(! $previewPending)
                <div class="mt-3 space-y-3">
                    @if($showApprovalEffectiveDate)
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-slate-600" for="approvalEffectiveYear">Year</label>
                                <select id="approvalEffectiveYear" wire:model="approvalEffectiveYear"
                                    class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('approvalEffectiveYear') border-red-400 @enderror">
                                    @foreach ($years as $yearOption)
                                        <option value="{{ $yearOption }}">{{ $yearOption }}</option>
                                    @endforeach
                                </select>
                                @error('approvalEffectiveYear') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-slate-600" for="approvalEffectiveMonth">Month</label>
                                <select id="approvalEffectiveMonth" wire:model="approvalEffectiveMonth"
                                    class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('approvalEffectiveMonth') border-red-400 @enderror">
                                    @foreach ($months as $monthNumber => $monthName)
                                        <option value="{{ $monthNumber }}">{{ $monthName }}</option>
                                    @endforeach
                                </select>
                                @error('approvalEffectiveMonth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    @endif
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Reason <span class="text-red-500">*</span></label>
                        <textarea wire:model="approvalReason" rows="2" maxlength="255"
                            class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('approvalReason') border-red-400 @enderror"
                            placeholder="Why is this change needed?"></textarea>
                        @error('approvalReason') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
                @endif

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeApprovalModal" x-on:click="closeEditConfirm()" class="rounded border px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        No
                    </button>
                    <button type="button" wire:click="confirmSaveForApproval" wire:loading.attr="disabled" wire:target="confirmSaveForApproval"
                        @disabled($previewPending || $changeRows === [])
                        class="rounded bg-blue-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        Yes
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
