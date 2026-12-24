<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[var(--color-erp-accent)] px-4 py-3 text-white">
        <div>
            <div class="text-xs uppercase tracking-wide text-white/80">{{ $moduleLabel }}</div>
            <h1 class="text-base font-semibold">{{ $pageLabel }}</h1>
        </div>
        <a
            href="{{ route('access-control.permissions.index') }}"
            class="rounded bg-red-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-white hover:bg-red-500"
        >
            ← Back
        </a>
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-slate-800">Role permissions</h2>
            <p class="mt-1 text-sm text-slate-600">Full permission includes create, edit and update. Partial permission is view only. Super admin is not listed because that role always has full access.</p>
        </div>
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

    @error('levels')
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</div>
    @enderror

    <div class="overflow-hidden rounded border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="erp-thead text-xs uppercase">
                <tr>
                    <th class="px-3 py-2">Role</th>
                    <th class="px-3 py-2">No access</th>
                    <th class="px-3 py-2">Partial (view only)</th>
                    <th class="px-3 py-2">Full (create, edit, update)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($roles as $role)
                    <tr class="border-t">
                        <td class="px-3 py-2 font-medium">{{ $role->name }}</td>
                        <td class="px-3 py-2">
                            <input type="radio" wire:model="levels.{{ $role->id }}" value="NONE" @disabled(! $canManage)>
                        </td>
                        <td class="px-3 py-2">
                            <input type="radio" wire:model="levels.{{ $role->id }}" value="PARTIAL" @disabled(! $canManage)>
                        </td>
                        <td class="px-3 py-2">
                            <input type="radio" wire:model="levels.{{ $role->id }}" value="FULL" @disabled(! $canManage)>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-3 py-6 text-center text-slate-500">No roles found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
