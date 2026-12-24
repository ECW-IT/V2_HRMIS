<div class="p-4">
    @if (session('error'))
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Pay groups</h1>
        </div>
        @if ($canConfigure)
            <button type="button" wire:click="openCreateGroup" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New pay group</button>
        @endif
    </div>

    <div class="mb-6 overflow-x-auto rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Code</th>
                    <th class="px-3 py-2">Name</th>
                    <th class="px-3 py-2">Active</th>
                    @if ($canConfigure)
                        <th class="px-3 py-2"></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($groups as $group)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $group->code }}</td>
                        <td class="px-3 py-2">{{ $group->name }}</td>
                        <td class="px-3 py-2">{{ $group->is_active ? 'Yes' : 'No' }}</td>
                        @if ($canConfigure)
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <x-action-icon-button variant="edit" wire:click="openEditGroup({{ $group->id }})" />
                                @if ($group->is_active)
                                    <x-action-icon-button variant="deactivate" wire:click="deactivateGroup({{ $group->id }})" />
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-6 text-center text-slate-500">No pay groups yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-slate-800">Pay group settings</h2>
        </div>
        @if ($canConfigure)
            <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New settings</button>
        @endif
    </div>

    <div class="overflow-x-auto rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Pay group</th>
                    <th class="px-3 py-2">From</th>
                    <th class="px-3 py-2">To</th>
                    <th class="px-3 py-2">Min days</th>
                    <th class="px-3 py-2">Absence divisor</th>
                    <th class="px-3 py-2">Extra day</th>
                    <th class="px-3 py-2">OT divisor</th>
                    <th class="px-3 py-2">Late cap</th>
                    @if ($canConfigure)
                        <th class="px-3 py-2"></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $row->payGroup?->name }}</td>
                        <td class="px-3 py-2">{{ $row->effective_from->toDateString() }}</td>
                        <td class="px-3 py-2">{{ $row->effective_to?->toDateString() ?? 'Open' }}</td>
                        <td class="px-3 py-2">{{ $row->min_full_days }}</td>
                        <td class="px-3 py-2">{{ $row->absence_divisor }}</td>
                        <td class="px-3 py-2">{{ $row->extra_day_divisor }} × {{ $row->extra_day_multiplier }}</td>
                        <td class="px-3 py-2">{{ $row->ot_hours_divisor }}</td>
                        <td class="px-3 py-2">{{ $row->late_cap_minutes }}</td>
                        @if ($canConfigure)
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @if ($row->effective_to === null)
                                    <x-action-icon-button variant="edit" wire:click="openEditSetting({{ $row->id }})" />
                                    <x-action-icon-button variant="end" wire:click="openEndSetting({{ $row->id }})" />
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-3 py-6 text-center text-slate-500">No pay group settings yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showGroupForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-lg rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">{{ $editingGroupId ? 'Edit pay group' : 'New pay group' }}</h2>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif
                <div class="mt-3 grid gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Code</label>
                        <input type="text" wire:model="group_code" @disabled($editingGroupId !== null) class="w-full rounded border px-3 py-2 text-sm disabled:bg-slate-100">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Name</label>
                        <input type="text" wire:model="group_name" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeGroupForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="saveGroup" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showEndForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">End pay group settings</h2>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif
                <div class="mt-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600">End on</label>
                    <input type="date" wire:model="end_on" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeEndForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="endSetting" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">End</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">{{ $editingSettingId ? 'Edit pay group settings' : 'New pay group settings' }}</h2>
                @if ($formError)
                    <div class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
                @endif
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-3">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Pay group</label>
                        <select wire:model.live="pay_group_id" @disabled($editingSettingId !== null) class="w-full rounded border px-3 py-2 text-sm disabled:bg-slate-100">
                            <option value="">Select pay group</option>
                            @foreach (($editingSettingId ? $groups : $activeGroups) as $group)
                                <option value="{{ $group->id }}">{{ $group->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Minimum full days</label>
                        <input type="text" wire:model="min_full_days" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Absence divisor</label>
                        <input type="number" wire:model="absence_divisor" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Extra day divisor</label>
                        <input type="number" wire:model="extra_day_divisor" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Extra day multiplier</label>
                        <input type="text" wire:model="extra_day_multiplier" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Bonus package limit</label>
                        <input type="text" wire:model="bonus_package_limit" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="extra_day_epf_liable" class="rounded border"> Extra days EPF liable
                    </label>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Late day divisor</label>
                        <input type="number" wire:model="late_day_divisor" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Late hours per day</label>
                        <input type="number" wire:model="late_hours_per_day" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Late hours per month</label>
                        <input type="number" wire:model="late_hours_per_month" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Late cap minutes</label>
                        <input type="number" wire:model="late_cap_minutes" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Late grace minutes</label>
                        <input type="number" wire:model="late_grace_minutes" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Half day late minutes</label>
                        <input type="number" wire:model="half_day_late_minutes" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Holiday work divisor</label>
                        <input type="number" wire:model="holiday_work_divisor" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">OT hours divisor</label>
                        <input type="number" wire:model="ot_hours_divisor" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">OT multiplier</label>
                        <input type="text" wire:model="ot_multiplier" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">OT grace minutes</label>
                        <input type="number" wire:model="ot_grace_minutes" class="w-full rounded border px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Effective from</label>
                        <input type="date" wire:model="effective_from" @disabled($editingSettingId !== null) class="w-full rounded border px-3 py-2 text-sm disabled:bg-slate-100">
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
