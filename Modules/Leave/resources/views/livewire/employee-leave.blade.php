<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h3 class="text-sm font-semibold text-slate-800">Leave</h3>
        <input type="month" wire:model.live="month" aria-label="Month" class="rounded border px-3 py-1.5 text-sm">
    </div>

    @if ($error !== '')
        <div class="rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</div>
    @endif

    <div class="overflow-hidden rounded bg-white shadow">
        <div class="border-b px-4 py-3 text-sm font-semibold text-slate-700">Requests</div>
        <table class="min-w-full text-sm">
            <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-3 py-2">Date</th>
                    <th class="px-3 py-2">Type</th>
                    <th class="px-3 py-2">Leave mode</th>
                    <th class="px-3 py-2">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($requests as $request)
                    <tr class="border-t">
                        <td class="px-3 py-2">{{ $request->date->toDateString() }}</td>
                        <td class="px-3 py-2">{{ $request->leaveType?->name }}</td>
                        <td class="px-3 py-2">{{ $request->portion->label() }}</td>
                        <td class="px-3 py-2">{{ ucfirst(strtolower($request->status->value)) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-6 text-center text-slate-500">No leave requests.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @foreach ($lines as $line)
        <div class="overflow-hidden rounded bg-white shadow">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3">
                <h4 class="text-sm font-semibold text-slate-700">{{ $line['type'] }} · {{ $periodLabel }}</h4>
                <p class="text-sm text-slate-700">Granted · Balance {{ $line['balance'] }}</p>
            </div>
            <table class="min-w-full text-sm">
                <thead class="erp-thead text-left text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-3 py-2">Entry</th>
                        <th class="px-3 py-2 text-right">Days</th>
                        <th class="px-3 py-2">Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($line['entries'] as $entry)
                        <tr class="border-t">
                            <td class="px-3 py-2">{{ $entry['kind'] }}</td>
                            <td class="px-3 py-2 text-right">{{ $entry['days'] }}</td>
                            <td class="px-3 py-2">{{ $entry['note'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    @can('leave.manage')
        <button type="button" wire:click="openAdjust" class="rounded border border-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-[var(--color-erp-accent)]">Adjust balance</button>
        @if ($showAdjust)
            <div class="rounded bg-white p-4 shadow">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Leave type</label>
                    <select wire:model="leaveTypeId" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">Choose</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}">{{ $type->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mt-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Days</label>
                    <input type="text" wire:model="days" class="w-32 rounded border px-3 py-2 text-sm">
                </div>
                <div class="mt-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Note</label>
                    <input type="text" wire:model="note" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <button type="button" wire:click="saveAdjust" class="mt-3 rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
            </div>
        @endif
    @endcan
</div>
