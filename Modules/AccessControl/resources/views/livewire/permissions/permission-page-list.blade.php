<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-slate-800">Permissions</h1>
            <p class="mt-1 text-sm text-slate-600">Choose a page, then give each role full access or view-only partial access. Super admin always has full access.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="mb-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif

    <input
        type="search"
        wire:model.live.debounce.300ms="search"
        placeholder="Search pages"
        class="mb-4 w-full max-w-sm rounded border border-slate-300 px-3 py-2 text-sm"
    >

    <div class="space-y-6">
        @forelse ($modules as $module)
            <section>
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">{{ $module['label'] }}</h2>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($module['pages'] as $page)
                        <a
                            href="{{ route('access-control.permissions.page', $page['key']) }}"
                            class="rounded border bg-white p-4 shadow-sm hover:border-[var(--color-erp-accent)]"
                        >
                            <div class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ $page['group'] }}</div>
                            <div class="mt-1 text-sm font-semibold text-slate-800">{{ $page['label'] }}</div>
                            <div class="mt-2 text-xs text-[var(--color-erp-accent)]">Set role permissions</div>
                        </a>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="rounded border bg-white px-3 py-6 text-center text-sm text-slate-500">No pages found.</div>
        @endforelse
    </div>
</div>
