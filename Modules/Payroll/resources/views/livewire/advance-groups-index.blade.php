<div class="p-4">
    @if ($formError && ! $showForm)
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Advance groups</h1>
            <p class="text-sm text-slate-500">Create a group against a pay period and schedule date.</p>
        </div>
        <button type="button" wire:click="openCreate" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">New group</button>
    </div>

    <div class="mb-4 max-w-xl rounded border bg-white p-4 shadow-sm">
        <label class="mb-1 block text-xs font-medium text-gray-600">Advance group</label>
        @if ($groups->isEmpty())
            <p class="text-sm text-slate-500">No advance groups yet.</p>
        @else
            <div class="flex flex-wrap items-end gap-2">
                <div class="min-w-[16rem] flex-1">
                    <select wire:model="selectedGroupId" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">Choose a group</option>
                        @foreach ($groups as $group)
                            <option value="{{ $group->id }}">
                                {{ $group->name }}
                                · {{ $group->status->value }}
                            </option>
                        @endforeach
                    </select>
                    @error('selectedGroupId')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <button
                    type="button"
                    wire:click="openSelected"
                    class="rounded bg-[var(--color-erp-accent)] px-3 py-2 text-sm font-medium text-white hover:opacity-90"
                >Open</button>
            </div>
            @php($selected = $groups->firstWhere('id', (int) $selectedGroupId))
            @if ($selected)
                <div class="mt-3 rounded border bg-slate-50 px-3 py-2 text-sm text-slate-700">
                    Code {{ $selected->code }}
                    · {{ $selected->payPeriod?->year }}-{{ str_pad((string) $selected->payPeriod?->month, 2, '0', STR_PAD_LEFT) }}
                    · {{ $selected->scheduled_date?->toDateString() }}
                    · {{ $selected->advances->count() }} employees
                    · {{ number_format((float) $selected->advances->sum('amount'), 2, '.', ',') }}
                </div>
            @endif
        @endif
    </div>

    @if ($showForm)
        <div class="mt-4 rounded bg-white p-4 shadow">
            @if ($formError)
                <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Pay period</label>
                    <select wire:model.live="payPeriodId" class="w-full rounded border px-3 py-2 text-sm">
                        <option value="">Choose a period</option>
                        @foreach ($periods as $period)
                            <option value="{{ $period->id }}">{{ $period->year }}-{{ str_pad((string) $period->month, 2, '0', STR_PAD_LEFT) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Schedule date</label>
                    <input type="date" wire:model.live="scheduledDate" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Group name</label>
                    <input type="text" wire:model="name" class="w-full rounded border px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Suggest %</label>
                    <input type="text" wire:model="percentage" placeholder="e.g. 50" class="w-full rounded border px-3 py-2 text-sm">
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="closeForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                <button type="button" wire:click="save" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
            </div>
        </div>
    @endif
</div>
