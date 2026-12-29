<div>
    <button type="button" wire:click="openDialog" wire:loading.attr="disabled" wire:target="openDialog"
        class="rounded border border-blue-600 px-3 py-1.5 text-sm text-blue-600 hover:bg-blue-50 disabled:opacity-50">
        Edit night - day after records
    </button>

    @if ($open)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4">
            <div class="popup mt-10 w-full max-w-5xl bg-white shadow-xl" role="dialog" aria-modal="true" aria-labelledby="day-after-title">
                <div class="flex items-center justify-between border-b px-5 py-3">
                    <h3 id="day-after-title" class="text-sm font-semibold text-gray-700">Edit night - day after records</h3>
                    <button type="button" wire:click="closeDialog" aria-label="Close" class="rounded border px-2 py-0.5 text-sm text-gray-700 hover:bg-gray-50">Close</button>
                </div>

                <div class="p-5">
                    @if ($notice !== '')
                        <div class="mb-4 rounded bg-green-100 px-4 py-2 text-sm text-green-700" role="status">{{ $notice }}</div>
                    @endif
                    @if ($errorsList !== [])
                        <div class="mb-4 rounded bg-red-100 px-4 py-2 text-sm text-red-700" role="alert">
                            <ul class="list-inside list-disc">
                                @foreach ($errorsList as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="mb-4 flex flex-wrap items-end gap-3">
                        <label class="block text-xs font-medium text-gray-600">
                            Define time range to <span class="text-red-500">*</span>
                            <input type="time" wire:model="until" max="11:59" class="mt-1 block rounded border px-3 py-1.5 text-sm">
                            @error('until') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </label>
                        <label class="block text-xs font-medium text-gray-600">
                            Date <span class="text-red-500">*</span>
                            <input type="date" wire:model="date" class="mt-1 block rounded border px-3 py-1.5 text-sm">
                            @error('date') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </label>
                        <button type="button" wire:click="find" wire:loading.attr="disabled" wire:target="find"
                            class="ml-auto rounded bg-blue-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">Find</button>
                    </div>

                    <p class="mb-3 text-xs text-gray-600">Select only the punches that ended the previous day's work. Unselected punches stay on their current work day.</p>

                    @if ($foundDate !== '')
                        <div class="max-h-[55vh] overflow-auto rounded border">
                            <table class="table-compact w-full text-left text-sm">
                                <thead class="erp-thead border-b">
                                    <tr>
                                        <th class="px-3 py-2">
                                            <button type="button" wire:click="selectAll" class="text-xs text-blue-600 hover:underline">Select all</button>
                                        </th>
                                        <th class="px-3 py-2">Emp no.</th>
                                        <th class="px-3 py-2">Employee</th>
                                        <th class="px-3 py-2">Previous day in</th>
                                        <th class="px-3 py-2">Out time</th>
                                        <th class="px-3 py-2">Work date</th>
                                        <th class="px-3 py-2">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    @forelse ($rows as $index => $row)
                                        <tr wire:key="day-after-{{ $row['punch_id'] }}" class="hover:bg-gray-50">
                                            <td class="px-3 py-2 text-center">
                                                <input type="checkbox" wire:model="selected" value="{{ $row['punch_id'] }}"
                                                    aria-label="Select {{ $row['employee_no'] }} {{ $row['punched_at'] }}"
                                                    @disabled(! $row['selectable'])>
                                            </td>
                                            <td class="px-3 py-2 font-mono text-xs">{{ $row['employee_no'] }}</td>
                                            <td class="px-3 py-2 text-xs">{{ $row['name'] }}</td>
                                            <td class="px-3 py-2 text-xs whitespace-nowrap">{{ $row['previous_in'] !== '' ? $row['previous_in'] : '—' }}</td>
                                            <td class="px-3 py-2 text-xs whitespace-nowrap">{{ $row['punched_at'] }}</td>
                                            <td class="px-3 py-2">
                                                <input type="date" wire:model="rows.{{ $index }}.target_date" aria-label="Work date for {{ $row['employee_no'] }}"
                                                    class="rounded border px-2 py-1 text-xs" @disabled(! $row['selectable'])>
                                            </td>
                                            <td class="px-3 py-2 text-xs">
                                                {{ $row['status'] }}
                                                @if ($row['can_undo'])
                                                    <button type="button" wire:click="undo({{ $row['adjustment_id'] }})" wire:loading.attr="disabled" wire:target="undo"
                                                        class="ml-1 text-xs text-blue-600 hover:underline disabled:opacity-50">{{ $row['undo_label'] }}</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9" class="px-3 py-6 text-center text-sm text-gray-500">No punches found in this time range.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" wire:click="closeDialog" class="rounded border px-4 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Cancel</button>
                        <button type="button" wire:click="update" wire:loading.attr="disabled" wire:target="update"
                            class="rounded bg-blue-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">Update</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
