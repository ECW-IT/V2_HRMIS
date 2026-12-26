<div class="p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[var(--color-erp-accent)] px-4 py-3 text-white">
        <div>
            <div class="text-xs uppercase tracking-wide text-white/80">Main role</div>
            <h1 class="text-base font-semibold">{{ $mainRoleName }} main role</h1>
        </div>
        <a
            href="{{ route('access-control.permissions.index') }}"
            class="rounded bg-red-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-white hover:bg-red-500"
        >
            ← Back
        </a>
    </div>

    @if (session('status'))
        <div class="mb-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Tick the view pages this main role can open. Sub-roles can use only these pages.</p>
        @if ($canManage)
            <button
                type="button"
                wire:click="save"
                class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90"
            >
                Save pages
            </button>
        @endif
    </div>

    @error('save')
        <div class="mb-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</div>
    @enderror

    <section class="mb-6 space-y-2">
        @foreach ($modules as $module)
            <div class="overflow-hidden rounded border bg-white">
                <button
                    type="button"
                    wire:click="toggleModule('{{ $module['key'] }}')"
                    class="flex w-full items-center justify-between px-3 py-2 text-left text-sm font-semibold text-slate-800"
                >
                    <span>{{ $module['label'] }}</span>
                    <span class="text-xs text-slate-400">{{ $openModule === $module['key'] ? 'Hide' : 'Show' }}</span>
                </button>
                <div @class(['space-y-2 border-t px-3 py-3', 'hidden' => $openModule !== $module['key']])>
                    @foreach ($module['pages'] as $page)
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                value="{{ $page['key'] }}"
                                wire:model="selectedPages"
                                @disabled(! $canManage)
                                class="rounded border-slate-300 text-[var(--color-erp-accent)] focus:ring-[var(--color-erp-accent)]"
                            >
                            <span>{{ $page['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </section>

    <section class="rounded border bg-white p-4">
        <h2 class="mb-3 text-sm font-semibold text-slate-800">Sub-roles</h2>
        <p class="mb-3 text-sm text-slate-600">Open a sub-role to give full access or partial access only.</p>
        <ul class="space-y-2">
            @forelse ($subRoles as $role)
                <li>
                    <a
                        href="{{ route('access-control.permissions.sub', [$mainRoleId, $role['id']]) }}"
                        class="flex items-center justify-between rounded border px-3 py-2 text-sm text-slate-700 hover:border-[var(--color-erp-accent)]"
                    >
                        <span>{{ $role['label'] }}</span>
                        <span class="text-xs text-[var(--color-erp-accent)]">Full or partial</span>
                    </a>
                </li>
            @empty
                <li class="text-sm text-slate-500">No sub-roles yet.</li>
            @endforelse
        </ul>
    </section>
</div>
