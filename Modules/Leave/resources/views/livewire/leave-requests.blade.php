<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Leave requests</h1>
        </div>
        @if ($canRequest)
            <button type="button" wire:click="openForm" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New leave</button>
        @endif
    </div>

    @if ($error !== '' && ! $showForm)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
    @endif

    @if ($notice !== '')
        <div class="mb-3 rounded border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $notice }}</div>
    @endif

    <div class="mb-3 grid gap-3 md:grid-cols-2 xl:grid-cols-5">
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Date from</label>
            <input type="date" wire:model.live="filterDateFrom" class="w-full rounded border px-3 py-1.5 text-sm">
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Date to</label>
            <input type="date" wire:model.live="filterDateTo" class="w-full rounded border px-3 py-1.5 text-sm">
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Section</label>
            <x-searchable-select
                model="filterOrgUnitId"
                :value="$filterOrgUnitId"
                :options="$sectionOptions"
                empty-label="All sections"
                aria-label="Section filter"
                search-placeholder="Search section"
                input-class="w-full rounded border px-3 py-1.5 text-sm"
            />
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Employee</label>
            <x-searchable-select
                model="filterEmploymentId"
                :value="$filterEmploymentId"
                :options="$employeeOptions"
                empty-label="All employees"
                aria-label="Employee filter"
                search-placeholder="Search employee"
                input-class="w-full rounded border px-3 py-1.5 text-sm"
            />
        </div>
        <div class="flex items-end">
            <button type="button" wire:click="clearFilters" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">Clear filters</button>
        </div>
    </div>

    <div class="overflow-x-auto rounded bg-white shadow">
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Employee no.</th>
                    <th class="px-3 py-2">Name</th>
                    <th class="px-3 py-2">Date</th>
                    <th class="px-3 py-2">Type</th>
                    <th class="px-3 py-2">Full / H/D</th>
                    <th class="px-3 py-2">Covering person</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($requests as $request)
                    <tr class="border-t" wire:key="leave-request-{{ $request->id }}">
                        <td class="px-3 py-2">{{ $request->employment?->employee_no }}</td>
                        <td class="px-3 py-2">{{ $request->employment?->person?->displayCallingName() }}</td>
                        <td class="px-3 py-2">{{ $request->date->toDateString() }}</td>
                        <td class="px-3 py-2">{{ $request->leaveType?->name }}</td>
                        <td class="px-3 py-2">{{ $request->portion->label() }}</td>
                        <td class="px-3 py-2">
                            @if ($request->coveringEmployment)
                                {{ $request->coveringEmployment->employee_no }} · {{ $request->coveringEmployment->person?->displayCallingName() }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-3 py-2">HR approved</td>
                        <td class="px-3 py-2">
                            <div class="flex flex-wrap items-center justify-end gap-1">
                                @if ($canCancel)
                                    <x-action-icon-button variant="cancel" label="Cancel leave" wire:click="cancel({{ $request->id }})" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">No leave requests.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm)
        @include('leave::livewire.dialogs.request-leave')
    @endif
</div>
