<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Leave approvers</h1>
            <p class="text-sm text-slate-500">Map who approves leave by employee or by section. Employee-wise mappings take priority over section-wise.</p>
        </div>
        @if ($canManage)
            <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New mapping</button>
        @endif
    </div>

    @if ($error !== '')
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
    @endif

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Scope</th>
                    <th class="px-3 py-2">Employee / Section</th>
                    <th class="px-3 py-2">Approved by</th>
                    <th class="px-3 py-2">Branch</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">From</th>
                    <th class="px-3 py-2">To</th>
                    <th class="px-3 py-2">Changed</th>
                    <th class="px-3 py-2">Changed by</th>
                    @if ($canManage)
                        <th class="px-3 py-2"></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t">
                        <td class="px-3 py-2">{{ $row->employment_id ? 'Employee' : 'Section' }}</td>
                        <td class="px-3 py-2">
                            @if ($row->employment)
                                {{ $row->employment->employee_no }} · {{ $row->employment->person?->name_with_initials }}
                            @else
                                {{ $row->orgUnit?->name }}
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            {{ $row->approverEmployment?->employee_no }} · {{ $row->approverEmployment?->person?->name_with_initials }}
                        </td>
                        <td class="px-3 py-2">{{ $row->location?->name ?? 'Any' }}</td>
                        <td class="px-3 py-2">{{ $row->status->label() }}</td>
                        <td class="px-3 py-2">{{ $row->effective_from?->toDateString() }}</td>
                        <td class="px-3 py-2">{{ $row->effective_to?->toDateString() ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $row->updated_at?->timezone(config('app.timezone'))->toDateTimeString() }}</td>
                        <td class="px-3 py-2">{{ $row->changedBy?->name ?? '—' }}</td>
                        @if ($canManage)
                            <td class="px-3 py-2 text-right">
                                @if ($row->status === \Modules\Leave\Enums\LeaveApproverStatus::ACTIVE && $row->effective_to === null)
                                    <x-action-icon-button variant="deactivate" wire:click="end({{ $row->id }})" />
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $canManage ? 10 : 9 }}" class="px-3 py-6 text-center text-slate-500">No leave approver mappings yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm && $canManage)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:p-6"
            wire:click.self="closeForm">
            <div class="popup mt-10 w-full max-w-2xl bg-white p-5 shadow-xl">
                <div class="mb-3 flex items-start justify-between gap-3 border-b pb-3">
                    <h2 class="text-base font-semibold text-slate-800">Add leave approver mapping</h2>
                    <x-action-icon-button variant="close" wire:click="closeForm" />
                </div>

                @if ($error !== '')
                    <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
                @endif

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Scope</label>
                        <select wire:model.live="scopeType" class="w-full rounded border px-3 py-2 text-sm">
                            <option value="SECTION">Section</option>
                            <option value="EMPLOYEE">Employee</option>
                        </select>
                        @error('scopeType') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    @if ($scopeType === 'EMPLOYEE')
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Employee</label>
                            <x-searchable-select
                                model="employmentId"
                                :value="$employmentId"
                                :options="$employeeOptions"
                                empty-label="Choose"
                                aria-label="Employee"
                                search-placeholder="Search employee"
                                input-class="w-full rounded border px-3 py-2 text-sm"
                            />
                            @if ($employeeOptions === [])
                                <p class="mt-1 text-xs text-slate-500">No active employees for the selected company.</p>
                            @endif
                            @error('employmentId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @else
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Section</label>
                            <x-searchable-select
                                model="orgUnitId"
                                :value="$orgUnitId"
                                :options="$sectionOptions"
                                empty-label="Choose"
                                aria-label="Section"
                                search-placeholder="Search section"
                                input-class="w-full rounded border px-3 py-2 text-sm"
                            />
                            @error('orgUnitId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Leave approved by</label>
                        <x-searchable-select
                            model="approverEmploymentId"
                            :value="$approverEmploymentId"
                            :options="$approverOptions"
                            empty-label="Choose"
                            aria-label="Leave approved by"
                            search-placeholder="Search employee"
                            input-class="w-full rounded border px-3 py-2 text-sm"
                        />
                        @if ($approverOptions === [])
                            <p class="mt-1 text-xs text-slate-500">No active employees for the selected company.</p>
                        @endif
                        @error('approverEmploymentId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Effective from</label>
                        <input type="date" wire:model="effectiveFrom" class="w-full rounded border px-3 py-2 text-sm">
                        @error('effectiveFrom') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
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
