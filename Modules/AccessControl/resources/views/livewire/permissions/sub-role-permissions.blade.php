<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[var(--color-erp-accent)] px-4 py-3 text-white">
        <div>
            <div class="text-xs uppercase tracking-wide text-white/80">{{ $mainRoleName }} main role</div>
            <h1 class="text-base font-semibold">{{ $subRoleLabel }}</h1>
        </div>
        <a
            href="{{ route('access-control.permissions.main', $mainRoleId) }}"
            class="rounded bg-red-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-white hover:bg-red-500"
        >
            ← Back
        </a>
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        {{-- <p class="text-sm text-slate-600">Full access can create, edit, update, delete, download reports and approve on the main role pages. Partial access is view only.</p> --}}
        @if ($canManage)
            <button
                type="button"
                wire:click="save"
                class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
            >
                Save permissions
            </button>
        @endif
    </div>

    @error('save')
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</div>
    @enderror

    <div class="overflow-hidden rounded border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="erp-thead text-xs uppercase">
                <tr>
                    <th class="px-3 py-2">Module</th>
                    <th class="px-3 py-2">Full access</th>
                    <th class="px-3 py-2">Partial access</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($modules as $module)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $module['label'] }}</td>
                        <td class="px-3 py-2">
                            <input
                                type="checkbox"
                                wire:click="toggleLevel('{{ $module['key'] }}', 'FULL')"
                                @checked(($moduleLevels[$module['key']] ?? '') === 'FULL')
                                @disabled(! $canManage)
                            >
                        </td>
                        <td class="px-3 py-2">
                            <input
                                type="checkbox"
                                wire:click="toggleLevel('{{ $module['key'] }}', 'PARTIAL')"
                                @checked(($moduleLevels[$module['key']] ?? '') === 'PARTIAL')
                                @disabled(! $canManage)
                            >
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
