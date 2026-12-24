<div class="p-4">
    <div class="mb-4">
        <h1 class="text-lg font-semibold text-slate-800">My approvals</h1>
    </div>

    <div class="mb-4 flex gap-2 border-b">
        <button type="button" wire:click="$set('tab', 'waiting')" @class([
            'px-3 py-2 text-sm font-medium border-b-2 -mb-px',
            'border-[var(--color-erp-accent)] text-[var(--color-erp-accent)]' => $tab === 'waiting',
            'border-transparent text-slate-500' => $tab !== 'waiting',
        ])>
            Waiting for me ({{ $waitingCount }})
        </button>
        <button type="button" wire:click="$set('tab', 'mine')" @class([
            'px-3 py-2 text-sm font-medium border-b-2 -mb-px',
            'border-[var(--color-erp-accent)] text-[var(--color-erp-accent)]' => $tab === 'mine',
            'border-transparent text-slate-500' => $tab !== 'mine',
        ])>
            My requests ({{ $mineCount }})
        </button>
    </div>

    @if ($notice !== '')
        <p class="mb-3 rounded bg-slate-100 px-3 py-2 text-sm text-slate-700">{{ $notice }}</p>
    @endif

    <div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ([
             'hrm' => 'HRIS',
            'attendance' => 'Attendance',
            'payroll' => 'Payroll',
            'others' => 'Others',
        ] as $key => $label)
            <button
                type="button"
                wire:click="selectModule('{{ $key }}')"
                @class([
                    'rounded border bg-white px-3 py-3 text-left transition',
                    'border-[var(--color-erp-accent)] ring-1 ring-[var(--color-erp-accent)]' => $moduleFilter === $key,
                    'border-slate-200 hover:border-slate-300' => $moduleFilter !== $key,
                ])
            >
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold text-slate-800">{{ $moduleCounts[$key] }}</p>
                <p class="mt-0.5 text-xs text-slate-500">
                    {{ $moduleCounts[$key] === 1 ? 'request' : 'requests' }}
                </p>
            </button>
        @endforeach
    </div>

    <div class="mb-3 flex flex-wrap items-end gap-3">
        <div class="max-w-xs">
            <label class="mb-1 block text-xs font-medium text-slate-600">Type</label>
            <select wire:model.live="typeFilter" class="w-full rounded border px-2 py-1.5 text-sm">
                <option value="">All types</option>
                @foreach ($typeOptions as $type)
                    <option value="{{ $type->code }}">{{ $type->name }}</option>
                @endforeach
            </select>
        </div>
        @if ($moduleFilter !== '')
            <button type="button" wire:click="clearModuleFilter" class="rounded border px-3 py-1.5 text-sm text-slate-600">
                Show all modules
            </button>
        @endif
        @if ($tab === 'waiting')
            <button
                type="button"
                wire:click="approveSelected"
                @disabled($selectedIds === [])
                class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white disabled:cursor-not-allowed disabled:opacity-50"
            >
                Approve selected
            </button>
            <button
                type="button"
                wire:click="openRejectSelected"
                @disabled($selectedIds === [])
                class="rounded border border-red-300 px-3 py-1.5 text-sm text-red-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
                Reject selected
            </button>
        @endif
    </div>

    @php($rows = $tab === 'waiting' ? $waiting : $mine)
    @php($colspan = $tab === 'waiting' ? 11 : 10)

    <div class="overflow-x-auto rounded border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="erp-thead text-xs uppercase">
                <tr>
                    @if ($tab === 'waiting')
                        <th class="px-3 py-2">
                            <input
                                type="checkbox"
                                aria-label="Select all"
                                wire:click="toggleAll"
                                @checked($allSelected)
                                @disabled($waiting->isEmpty())
                            />
                        </th>
                    @endif
                    <th class="px-3 py-2">Request no.</th>
                    <th class="px-3 py-2">Type</th>
                    <th class="px-3 py-2">Employee no.</th>
                    <th class="px-3 py-2">Employee name</th>
                    <th class="px-3 py-2">Field</th>
                    <th class="px-3 py-2">Old value</th>
                    <th class="px-3 py-2">New value</th>
                    <th class="px-3 py-2">Reason</th>
                    <th class="px-3 py-2">Requested by</th>
                    <th class="px-3 py-2">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $request)
                    @php($display = $displays[$request->id])
                    <tr class="border-t align-top" wire:key="approval-{{ $request->id }}">
                        @if ($tab === 'waiting')
                            <td class="px-3 py-2">
                                <input type="checkbox" wire:model.live="selectedIds" value="{{ $request->id }}" />
                            </td>
                        @endif
                        <td class="px-3 py-2 font-medium">#{{ $request->groupId() }}</td>
                        <td class="px-3 py-2">{{ $request->definition->name }}</td>
                        <td class="px-3 py-2">{{ $display['employee_no'] }}</td>
                        <td class="px-3 py-2">{{ $display['employee_name'] }}</td>
                        @if ($display['hidden'])
                            <td class="px-3 py-2" colspan="3">{{ $display['hidden'] }}</td>
                        @else
                            <td class="px-3 py-2">{{ $display['field'] }}</td>
                            <td class="px-3 py-2 break-words">{{ $display['old'] }}</td>
                            <td class="px-3 py-2 break-words">{{ $display['new'] }}</td>
                        @endif
                        <td class="px-3 py-2 break-words">{{ $display['reason'] }}</td>
                        <td class="px-3 py-2">{{ $request->requester?->name ?? '—' }}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            @if ($tab === 'waiting')
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <x-action-icon-button variant="view" label="Review" wire:click="open({{ $request->id }})" />
                                    <x-action-icon-button variant="approve" label="Approve" wire:click="approveRow({{ $request->id }})" />
                                    <x-action-icon-button variant="refuse" label="Reject" wire:click="openReject({{ $request->id }})" />
                                </div>
                            @elseif ($request->status->value === 'PENDING')
                                <x-action-icon-button variant="cancel" label="Cancel" wire:click="cancel({{ $request->id }})" />
                            @else
                                <span class="text-xs text-slate-500">{{ $request->status->value }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $colspan }}" class="px-3 py-6 text-center text-slate-500">No requests.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($selected)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-3xl rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">Request #{{ $selected->id }} — {{ $selected->definition->name }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $selected->company?->name }} · by {{ $selected->requester?->name }}
                </p>

                <div class="mt-3 overflow-hidden rounded border">
                    @if ($hideCompensationPayload)
                        <p class="px-3 py-4 text-sm text-slate-600">Compensation change (hidden)</p>
                    @else
                        <table class="min-w-full text-sm">
                            <thead class="erp-thead text-xs uppercase">
                                <tr>
                                    <th class="px-3 py-2 text-left">Field</th>
                                    <th class="px-3 py-2 text-left">Current</th>
                                    <th class="px-3 py-2 text-left">Requested</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($reviewRows as $row)
                                    <tr @class(['border-t', 'bg-amber-50' => $row['changed']])>
                                        <td class="px-3 py-2 font-medium">{{ $row['field'] }}</td>
                                        <td class="px-3 py-2 break-words">{{ $row['current'] }}</td>
                                        <td class="px-3 py-2 break-words">{{ $row['requested'] }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-3 py-4 text-center text-slate-500">No change details.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    @endif
                </div>

                <div class="mt-3">
                    <label class="mb-1 block text-xs font-medium text-slate-600">Remarks</label>
                    <textarea wire:model="remarks" rows="2" class="w-full rounded border px-3 py-2 text-sm"></textarea>
                    @error('remarks') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <x-action-icon-button variant="close" wire:click="close" />
                    <button type="button" wire:click="reject" class="rounded border border-red-300 px-3 py-1.5 text-sm text-red-700">Reject</button>
                    <button type="button" wire:click="approve" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Approve</button>
                </div>
            </div>
        </div>
    @endif

    @if ($rejectOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-800">
                    {{ $rejectBulk ? 'Reject selected requests' : 'Reject request #'.($rejectIds[0] ?? '') }}
                </h2>
                <div class="mt-3">
                    <label class="mb-1 block text-xs font-medium text-slate-600">Remarks</label>
                    <textarea wire:model="remarks" rows="2" class="w-full rounded border px-3 py-2 text-sm"></textarea>
                    @error('remarks') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeReject" class="rounded border px-3 py-1.5 text-sm text-slate-600">Cancel</button>
                    <button type="button" wire:click="confirmReject" class="rounded border border-red-300 px-3 py-1.5 text-sm text-red-700">Reject</button>
                </div>
            </div>
        </div>
    @endif
</div>
