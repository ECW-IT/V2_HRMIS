<div class="w-full px-4 py-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">Incomplete attendance</h1>
        {{-- <p class="mt-1 text-xs text-slate-500">Missing first in or last out, or incomplete presence. Present, absent, and on leave are excluded.</p> --}}
    </div>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <label class="text-xs text-slate-500">Date from
            <input type="date" wire:model="from" class="mt-1 block rounded border px-3 py-1.5 text-sm">
        </label>
        <label class="text-xs text-slate-500">Date to
            <input type="date" wire:model="to" class="mt-1 block rounded border px-3 py-1.5 text-sm">
        </label>
        <button type="button" wire:click="applyFilters" class="rounded border px-3 py-1.5 text-sm">Filter</button>
        @if ($canAdjust)
            <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">Save</button>
        @endif
    </div>

    @if ($notice !== '')
        <p @class([
            'mb-4 rounded border px-3 py-2 text-sm',
            'border-emerald-200 bg-emerald-50 text-emerald-800' => $noticeTone === 'success',
            'border-red-200 bg-red-50 text-red-700' => $noticeTone === 'error',
            'border-slate-200 bg-slate-50 text-slate-700' => $noticeTone === 'info',
        ])>{{ $notice }}</p>
    @endif

    <div class="overflow-hidden rounded border bg-white">
        <table class="table-compact min-w-full w-full text-left">
            <thead class="erp-thead text-xs uppercase">
                <tr>
                    @if ($canAdjust)
                        <th class="px-3 py-2">
                            <input type="checkbox" aria-label="Select all" wire:click="toggleAll" @checked($allSelected) @disabled($rows === [])>
                        </th>
                    @endif
                    <th class="px-3 py-2">Date</th>
                    <th class="px-3 py-2">Section</th>
                    <th class="px-3 py-2">Emp no</th>
                    <th class="px-3 py-2">Name</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">First in</th>
                    <th class="px-3 py-2">Last out</th>
                    <th class="px-3 py-2">Super OT first</th>
                    <th class="px-3 py-2">Super OT last</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $index => $row)
                    <tr class="border-t bg-amber-50" wire:key="incomplete-{{ $row['employment_id'] }}-{{ $row['date'] }}">
                        @if ($canAdjust)
                            <td class="px-3 py-2">
                                <input type="checkbox" wire:model.live="selected" value="{{ $row['employment_id'] }}|{{ $row['date'] }}">
                            </td>
                        @endif
                        <td class="px-3 py-2">{{ \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $row['date'], config('app.timezone'))->format('l, Y-m-d') }}</td>
                        <td class="px-3 py-2">{{ $row['section'] }}</td>
                        <td class="px-3 py-2">{{ $row['employee_no'] }}</td>
                        <td class="px-3 py-2">{{ $row['name'] }}</td>
                        <td class="px-3 py-2">{{ $row['status'] }}</td>
                        <td class="px-3 py-2">
                            <input
                                type="time"
                                step="1"
                                wire:model="rows.{{ $index }}.in"
                                class="rounded border px-2 py-1 text-sm"
                                @disabled(! $canAdjust)
                            >
                        </td>
                        <td class="px-3 py-2">
                            <input
                                type="time"
                                step="1"
                                wire:model="rows.{{ $index }}.out"
                                class="rounded border px-2 py-1 text-sm"
                                @disabled(! $canAdjust)
                            >
                        </td>
                        <td class="px-3 py-2">{{ $row['super_ot_first'] ?? '' }}</td>
                        <td class="px-3 py-2">
                            <input
                                type="time"
                                step="1"
                                wire:model="rows.{{ $index }}.super_ot_last"
                                class="rounded border px-2 py-1 text-sm"
                                @disabled(! $canAdjust)
                            >
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canAdjust ? 10 : 9 }}" class="px-3 py-4 text-sm text-slate-500">No incomplete attendance for this date range.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
