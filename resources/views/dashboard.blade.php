<x-layouts.app title="Dashboard">
    <div style="margin:0;padding:0.65rem 0.75rem 0;">
        <div style="font-size:1.05rem;font-weight:700;color:#0f172a;">Dashboard</div>
        @auth
            <div style="font-size:0.75rem;color:#64748b;">Welcome back, {{ auth()->user()->name }}!</div>
        @endauth
    </div>

    @can('employee.view')
        <div style="margin:0;padding:0.65rem 0.75rem 0.75rem;">
            <livewire:corehr.home-dashboard />
        </div>
    @else
        <div class="dash-card" style="margin:0;">
            <x-module-launcher />
        </div>
    @endcan

</x-layouts.app>
