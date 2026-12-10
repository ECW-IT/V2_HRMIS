@if ($showEmployeesModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeEmployees">
        <div class="flex max-h-[90vh] w-full max-w-lg flex-col rounded-lg bg-white p-4 shadow-xl">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-slate-800">{{ $employeesModalTitle }}</h2>
                <button type="button" wire:click="closeEmployees" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                    Close
                </button>
            </div>

            <div class="mt-3 overflow-y-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="erp-thead text-xs uppercase">
                        <tr>
                            <th class="px-3 py-2">Employee no.</th>
                            <th class="px-3 py-2">Name</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($employeesModalRows as $row)
                            <tr class="border-t" wire:key="org-emp-{{ $row['id'] }}">
                                <td class="px-3 py-2 font-mono text-xs">
                                    <a href="{{ route('employees.show', $row['id']) }}" class="text-blue-600 hover:underline">
                                        {{ $row['employee_no'] }}
                                    </a>
                                </td>
                                <td class="px-3 py-2">
                                    <a href="{{ route('employees.show', $row['id']) }}" class="text-slate-800 hover:underline">
                                        {{ $row['name'] !== '' ? $row['name'] : '—' }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2" class="px-3 py-6 text-center text-slate-500">No active employees.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
