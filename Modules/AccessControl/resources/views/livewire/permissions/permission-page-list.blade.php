<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Permissions</h1>
            {{-- <p class="mt-1 text-sm text-slate-600">Choose a main role, then set the view pages it can open.</p> --}}
        </div>
    </div>

    @if (session('status'))
        <div class="mb-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        @forelse ($mainRoles as $mainRole)
            <a
                href="{{ route('access-control.permissions.main', $mainRole['id']) }}"
                class="rounded border bg-white p-4 shadow-sm hover:border-[var(--color-erp-accent)]"
            >
                <div class="text-xs font-medium uppercase tracking-wide text-slate-400">Main role</div>
                <div class="mt-1 text-base font-semibold text-slate-800">{{ $mainRole['name'] }} main role</div>
                <div class="mt-2 text-sm text-slate-600">{{ $mainRole['role_count'] }} sub-roles</div>
                <div class="mt-2 text-xs text-[var(--color-erp-accent)]">Set pages</div>
            </a>
        @empty
            <div class="rounded border bg-white px-3 py-6 text-center text-sm text-slate-500">No main roles found.</div>
        @endforelse
    </div>
</div>
