<x-layouts.app>
    <div class="mx-auto max-w-6xl px-6 py-8">
        {{-- <div class="mb-8">
            <h1 class="text-2xl font-semibold text-slate-800">ECW HRMIS</h1>
        </div> --}}

        @can('employee.view')
            <livewire:corehr.home-dashboard />
        @endcan

        @role('super-admin')
            <livewire:corehr.readiness-home-tile />
        @endrole

        <div>
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-slate-400">Modules</h2>
            <div class="rounded-xl border bg-white p-6 shadow-sm">
                <x-module-launcher />
            </div>
        </div>
    </div>
</x-layouts.app>
