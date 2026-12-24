<div class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-black/40 p-6">
    <div class="relative mt-6 w-full max-w-4xl overflow-visible rounded bg-white p-5 shadow-xl">
        <div class="mb-3 flex items-start justify-between gap-3">
            <h3 class="text-base font-semibold text-slate-800">New leave</h3>
            <x-action-icon-button variant="close" wire:click="closeForm" />
        </div>

        @if ($error !== '')
            <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
        @endif

        <div class="flex flex-wrap gap-4 text-sm text-slate-700">
            <label class="inline-flex items-center gap-1.5">
                <input type="radio" value="employee" wire:model.live="applyMode" class="border-slate-300">
                Employee wise
            </label>
            <label class="inline-flex items-center gap-1.5">
                <input type="radio" value="department" wire:model.live="applyMode" class="border-slate-300">
                Department wise
            </label>
        </div>

        <div class="mt-3 grid gap-4 md:grid-cols-2">
            <div class="space-y-3">
                @if ($applyMode === 'employee')
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Employee</label>
                        <x-searchable-select
                            model="employmentId"
                            :value="$employmentId"
                            :options="$employeeOptions"
                            empty-label="Choose"
                            aria-label="Employee"
                            search-placeholder="Search employee number or name"
                            input-class="w-full rounded border px-3 py-2 text-sm"
                        />
                        @error('employmentId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Covering person</label>
                        <x-searchable-select
                            model="coveringEmploymentId"
                            :value="$coveringEmploymentId"
                            :options="$coveringOptions"
                            empty-label="Choose"
                            aria-label="Covering person"
                            search-placeholder="Search covering person"
                            input-class="w-full rounded border px-3 py-2 text-sm"
                        />
                        @error('coveringEmploymentId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @else
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Department</label>
                        <x-searchable-select
                            model="departmentId"
                            :value="$departmentId"
                            :options="$sectionOptions"
                            empty-label="Choose"
                            aria-label="Department"
                            search-placeholder="Search department"
                            input-class="w-full rounded border px-3 py-2 text-sm"
                        />
                        @error('departmentId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    @if ($departmentId !== '')
                        <div>
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <label class="text-xs font-medium text-gray-600">Employees ({{ count($selectedEmploymentIds) }} selected)</label>
                                @if (count($departmentEmployees) > 0)
                                    <div class="flex gap-2 text-xs">
                                        <button type="button" wire:click="selectAllDepartmentEmployees" class="text-[var(--color-erp-accent)] hover:underline">Select all</button>
                                        <button type="button" wire:click="clearDepartmentEmployees" class="text-slate-600 hover:underline">Clear</button>
                                    </div>
                                @endif
                            </div>
                            <div class="max-h-56 overflow-y-auto rounded border">
                                @forelse ($departmentEmployees as $option)
                                    <label class="flex items-center gap-2 border-b px-3 py-1.5 text-sm last:border-b-0" wire:key="dept-emp-{{ $option['id'] }}">
                                        <input type="checkbox" value="{{ $option['id'] }}" wire:model.live="selectedEmploymentIds" class="rounded border-slate-300">
                                        {{ $option['label'] }}
                                    </label>
                                @empty
                                    <div class="px-3 py-3 text-sm text-slate-500">No active employees in this department.</div>
                                @endforelse
                            </div>
                            @error('selectedEmploymentIds') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endif
                @endif

                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                    <textarea wire:model="reason" rows="3" class="w-full rounded border px-3 py-2 text-sm"></textarea>
                    @error('reason') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="space-y-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Leave type</label>
                    <select wire:model.live="leaveTypeId" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">Choose</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}">{{ $type->name }}</option>
                        @endforeach
                    </select>
                    @error('leaveTypeId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    @if ($selectedType)
                        <div class="mt-1 text-sm text-slate-700">{{ $selectedType->name }} · {{ $selectedTypeRule }}</div>
                    @endif
                    @if ($balance)
                        <div class="mt-1 text-sm text-slate-700">{{ $balance['label'] }} available: {{ $balance['available'] }}</div>
                    @endif
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Date from</label>
                        <input type="date" wire:model.live="dateFrom" class="w-full rounded border px-3 py-2 text-sm">
                        @error('dateFrom') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Date to</label>
                        <input type="date" wire:model.live="dateTo" class="w-full rounded border px-3 py-2 text-sm">
                        @error('dateTo') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Full / H/D</label>
                        <select wire:model.live="dayType" class="w-full rounded border px-3 py-2 text-sm">
                            <option value="FULL">Full day</option>
                            @if ($allowsHalfDay)
                                <option value="HALF">H/D</option>
                            @endif
                        </select>
                        @error('dayType') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Morning / Evening</label>
                        @if ($dayType === 'HALF')
                            <select wire:model="period" class="w-full rounded border px-3 py-2 text-sm">
                                <option value="MORNING">Morning</option>
                                <option value="EVENING">Evening</option>
                            </select>
                        @else
                            <input type="text" value="Full day" readonly class="w-full rounded border bg-slate-50 px-3 py-2 text-sm text-slate-700">
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 flex justify-end gap-2">
            <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
            <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
        </div>
    </div>
</div>
