<div class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-black/40 p-6">
    <div class="relative mt-6 w-full max-w-4xl overflow-visible rounded bg-white p-5 shadow-xl">
        <div class="mb-3 flex items-start justify-between gap-3">
            <h3 class="text-base font-semibold text-slate-800">{{ $isEditing ? 'Edit leave' : 'New leave' }}</h3>
            <x-action-icon-button variant="close" wire:click="closeForm" />
        </div>

        @if ($error !== '')
            <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
        @endif

        <div class="mt-3 grid gap-4 md:grid-cols-2">
            <div class="space-y-3">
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
                    <label class="mb-1 block text-xs font-medium text-gray-600">Reason</label>
                    <textarea wire:model="reason" rows="4" class="w-full rounded border px-3 py-2 text-sm"></textarea>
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
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Section</label>
                    <input type="text" value="{{ $sectionName }}" readonly class="w-full rounded border bg-slate-50 px-3 py-2 text-sm text-slate-700">
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Approved by</label>
                    <input type="text" value="{{ $approvedByName }}" readonly class="w-full rounded border bg-slate-50 px-3 py-2 text-sm text-slate-700" placeholder="No leave approver configured">
                    @error('approvedByEmploymentId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="mt-4 flex items-center justify-between gap-3">
            <label class="text-xs font-medium text-gray-600">Leave dates</label>
            @unless ($isEditing)
                <x-action-icon-button variant="add" label="Add date" wire:click="addDateRow" />
            @endunless
        </div>

        <div class="mt-2 overflow-visible rounded border">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-3 py-2">Date</th>
                        <th class="px-3 py-2">Full / H/D</th>
                        <th class="px-3 py-2">Morning / Evening</th>
                        <th class="px-3 py-2">Covering person</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dateRows as $index => $row)
                        <tr class="border-t" wire:key="leave-date-row-{{ $index }}">
                            <td class="px-3 py-2 align-top">
                                <input type="date" wire:model.live="dateRows.{{ $index }}.date" class="w-full min-w-[10rem] rounded border px-2 py-1.5 text-sm">
                                @error("dateRows.{$index}.date") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-3 py-2 align-top">
                                <select wire:model.live="dateRows.{{ $index }}.dayType" class="w-full rounded border px-2 py-1.5 text-sm">
                                    <option value="FULL">Full day</option>
                                    @if ($allowsHalfDay)
                                        <option value="HALF">H/D</option>
                                    @endif
                                </select>
                                @error("dateRows.{$index}.dayType") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-3 py-2 align-top">
                                @if (($row['dayType'] ?? 'FULL') === 'HALF')
                                    <select
                                        wire:model="dateRows.{{ $index }}.period"
                                        class="w-full rounded border px-2 py-1.5 text-sm"
                                    >
                                        <option value="MORNING">Morning</option>
                                        <option value="EVENING">Evening</option>
                                    </select>
                                    @error("dateRows.{$index}.period") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                @else
                                    <input type="text" value="Full day" readonly class="w-full rounded border bg-slate-50 px-2 py-1.5 text-sm text-slate-700">
                                @endif
                            </td>
                            <td class="relative z-10 px-3 py-2 align-top min-w-[14rem] overflow-visible">
                                <x-searchable-select
                                    model="dateRows.{{ $index }}.coveringEmploymentId"
                                    :value="$row['coveringEmploymentId'] ?? ''"
                                    :options="$coveringOptions"
                                    empty-label="Choose"
                                    aria-label="Covering person"
                                    search-placeholder="Search covering person"
                                    input-class="w-full rounded border px-2 py-1.5 text-sm"
                                    placement="top"
                                />
                                @error("dateRows.{$index}.coveringEmploymentId") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-3 py-2 align-top text-right">
                                @unless ($isEditing)
                                    @if (count($dateRows) > 1)
                                        <x-action-icon-button variant="remove" label="Remove date" wire:click="removeDateRow({{ $index }})" />
                                    @endif
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @error('dateRows') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

        @foreach ($balances as $balance)
            <p class="mt-2 text-sm text-slate-700">{{ $balance['label'] }} available: {{ $balance['available'] }}</p>
        @endforeach

        <p class="mt-3 text-xs text-slate-500">Approval flow: leave approver, then HR. Super Admin / HR Manager can mark as pre-approved.</p>

        @if (! $isEditing)
            @can('leave.manage')
                <label class="mt-3 flex items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" wire:model="preApproved" class="rounded border-slate-300">
                    Pre-approved
                </label>
            @endcan
        @endif

        <div class="mt-4 flex justify-end gap-2">
            <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
            <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
        </div>
    </div>
</div>
