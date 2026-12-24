<div class="w-full space-y-4 px-4 py-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-lg font-semibold text-gray-800">Late review</h1>
        <div class="flex flex-wrap items-end gap-3">
            <label class="text-xs text-gray-600">Search
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Employee number or calling name" class="mt-1 block w-64 rounded border px-3 py-1 text-sm">
            </label>
            <label class="text-xs text-gray-600">Period
                <select wire:model.live="periodId" class="mt-1 block rounded border px-3 py-1 text-sm">
                    @foreach($periods as $item)
                        <option value="{{ $item->id }}">{{ $item->year }}-{{ str_pad((string) $item->month, 2, '0', STR_PAD_LEFT) }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    @if($notice !== '')
        <p class="rounded bg-green-100 px-4 py-2 text-sm text-green-700">{{ $notice }}</p>
    @endif
    @if($error !== '' && $expandedEmploymentId === null)
        <p class="rounded bg-red-100 px-4 py-2 text-sm text-red-700">{{ $error }}</p>
    @endif

    <div class="overflow-x-auto rounded bg-white shadow">
        <table class="w-full table-compact text-sm">
            <thead class="erp-thead border-b">
                <tr>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Employee no.</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Calling name</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Period</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600">Late minutes</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600">Chargeable late minutes</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($groups as $group)
                    <tr class="hover:bg-gray-50" wire:key="late-summary-{{ $group['employment_id'] }}">
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $group['employee_no'] }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $group['name'] }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $periodLabel }}</td>
                        <td class="px-3 py-1.5 text-right text-xs">
                            <button type="button"
                                wire:click="openDetails({{ $group['employment_id'] }})"
                                class="font-medium text-blue-700 hover:underline">
                                {{ $group['late_count'] }}
                            </button>
                        </td>
                        <td class="px-3 py-1.5 text-right text-xs text-gray-700">{{ $group['chargeable'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-3 py-6 text-center text-sm text-gray-500">
                            {{ trim($search) !== '' ? 'No late minutes match this employee.' : 'No late minutes in this period.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @php
        $detailGroup = collect($groups)->firstWhere('employment_id', $expandedEmploymentId);
    @endphp

    @if($detailGroup)
        <div class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:p-6"
            wire:key="late-detail-modal-{{ $detailGroup['employment_id'] }}"
            wire:click.self="closeDetails">
            <div class="popup mt-8 w-full max-w-3xl bg-white p-5 shadow-xl">
                <div class="mb-3 flex flex-wrap items-start justify-between gap-3 border-b pb-3">
                    <div>
                        <h2 class="text-base font-semibold text-gray-800">Late details</h2>
                        <p class="mt-0.5 text-sm text-gray-600">
                            {{ $detailGroup['employee_no'] }} · {{ $detailGroup['name'] }}
                            <span class="text-gray-400">—</span>
                            {{ $periodLabel }}
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        <p class="text-sm text-gray-700">Chargeable late minutes: {{ $detailGroup['chargeable'] }}</p>
                        <x-action-icon-button variant="close" wire:click="closeDetails" />
                    </div>
                </div>

                @if($error !== '')
                    <p class="mb-3 rounded bg-red-100 px-3 py-2 text-sm text-red-700">{{ $error }}</p>
                @endif

                <div class="overflow-x-auto rounded border">
                    <table class="w-full table-compact text-sm">
                        <thead class="erp-thead border-b">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Date</th>
                                <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600">Morning late</th>
                                <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600">Evening late</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach($detailGroup['rows'] as $row)
                                <tr>
                                    <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row->work_date->format('l, Y-m-d') }}</td>
                                    <td class="px-3 py-1.5 text-right text-xs text-gray-700">{{ (int) $row->late_in_minutes }}</td>
                                    <td class="px-3 py-1.5 text-right text-xs text-gray-700">{{ (int) $row->early_out_minutes }}</td>
                                    <td class="px-3 py-1.5 text-xs">
                                        @if($row->late_waived)
                                            <span class="text-gray-500">Waived</span>
                                        @else
                                            @can('late.waive')
                                                <button type="button" wire:click="openWaive({{ $row->id }})" class="text-blue-700 hover:underline">Waive late</button>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($activeId)
                    <div class="mt-4 rounded border border-slate-200 bg-slate-50 p-4">
                        <h3 class="text-sm font-semibold text-gray-800">Waive late</h3>
                        <label class="mt-3 block text-xs text-gray-600">Reason
                            <input type="text" wire:model="reason" class="mt-1 w-full rounded border px-3 py-2 text-sm" />
                        </label>
                        <div class="mt-3 flex justify-end gap-2">
                            <button type="button" wire:click="closeWaive" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-white">Cancel</button>
                            <button type="button" wire:click="saveWaive" class="rounded bg-blue-600 px-3 py-1.5 text-sm text-white hover:bg-blue-700">Save</button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
