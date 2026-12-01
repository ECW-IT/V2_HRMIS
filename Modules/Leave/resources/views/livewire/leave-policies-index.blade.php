<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Leave policies</h1>
            <p class="text-sm text-slate-500">Days granted per pay period by company, category and employment type.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <label class="text-sm text-slate-600">
                Filter by type
                <select wire:model.live="filterTypeId" class="ml-2 rounded border px-2 py-1.5 text-sm">
                    <option value="">All</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->id }}">{{ $type->code }}</option>
                    @endforeach
                </select>
            </label>
            @if ($canManage)
                <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New policy</button>
            @endif
        </div>
    </div>

    <div class="overflow-hidden rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Leave type</th>
                    <th class="px-3 py-2">Company</th>
                    <th class="px-3 py-2">Category</th>
                    <th class="px-3 py-2">Employment type</th>
                    <th class="px-3 py-2">Days</th>
                    <th class="px-3 py-2">From</th>
                    <th class="px-3 py-2">To</th>
                    @if ($canManage)
                        <th class="px-3 py-2"></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($policies as $policy)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $policy->leaveType?->code }}</td>
                        <td class="px-3 py-2">{{ $policy->company?->name ?? 'Any' }}</td>
                        <td class="px-3 py-2">{{ $policy->employeeCategory?->name ?? 'Any' }}</td>
                        <td class="px-3 py-2">{{ $policy->employment_type ?? 'Any' }}</td>
                        <td class="px-3 py-2">{{ $policy->days_per_period }}</td>
                        <td class="px-3 py-2">{{ $policy->effective_from?->toDateString() }}</td>
                        <td class="px-3 py-2">{{ $policy->effective_to?->toDateString() ?? 'Open' }}</td>
                        @if ($canManage)
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <x-action-icon-button variant="edit" wire:click="edit({{ $policy->id }})" />
                                @if ($policy->effective_to === null)
                                    <x-action-icon-button variant="end" wire:click="end({{ $policy->id }})" />
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">No leave policies yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm && $canManage)
        <div class="mt-4 rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-base font-medium text-slate-800">{{ $editingId ? 'Edit policy' : 'Add policy' }}</h2>
            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Leave type</label>
                    <select wire:model="leaveTypeId" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">Select</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}">{{ $type->code }} — {{ $type->name }}</option>
                        @endforeach
                    </select>
                    @error('leaveTypeId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Company</label>
                    <select wire:model="companyId" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">Any</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}">{{ $company->name }}</option>
                        @endforeach
                    </select>
                    @error('companyId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Category</label>
                    <select wire:model="employeeCategoryId" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">Any</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @error('employeeCategoryId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Employment type</label>
                    <select wire:model="employmentType" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">Any</option>
                        @foreach ($employmentTypes as $type)
                            <option value="{{ $type->value }}">{{ ucfirst(strtolower($type->value)) }}</option>
                        @endforeach
                    </select>
                    @error('employmentType') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Days per period</label>
                    <input type="text" wire:model="daysPerPeriod" class="w-full rounded border px-3 py-2 text-sm">
                    @error('daysPerPeriod') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Effective from</label>
                    <input type="date" wire:model="effectiveFrom" class="w-full rounded border px-3 py-2 text-sm">
                    @error('effectiveFrom') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="$set('showForm', false)" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
            </div>
        </div>
    @endif

    <div class="mt-4 rounded bg-white p-4 shadow">
        <h2 class="mb-3 text-base font-medium text-slate-800">Who gets what</h2>
        <div class="grid gap-3 md:grid-cols-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Employment</label>
                <select wire:model="whoEmploymentId" class="w-full rounded border px-3 py-2 text-sm">
                    <option value="">Choose</option>
                    @foreach ($employments as $employment)
                        <option value="{{ $employment->id }}">{{ $employment->employee_no }} · {{ $employment->person?->name_with_initials }}</option>
                    @endforeach
                </select>
                @error('whoEmploymentId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Date</label>
                <input type="date" wire:model="whoDate" class="w-full rounded border px-3 py-2 text-sm">
                @error('whoDate') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-end">
                <button type="button" wire:click="whoGetsWhat" class="rounded border px-3 py-1.5 text-sm">Show</button>
            </div>
        </div>
        @if ($whoResult)
            <p class="mt-3 text-sm text-slate-700">{{ $whoResult }}</p>
        @endif
    </div>
</div>
