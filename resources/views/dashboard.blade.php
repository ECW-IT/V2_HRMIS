<x-layouts.app title="Dashboard">
    @can('employee.view')
        <div class="home-dash-wrap">
            <livewire:corehr.home-dashboard />
        </div>
    @else
        <div class="dash-card" style="margin:0.75rem;">
            <x-module-launcher />
        </div>
    @endcan

    <p class="home-dash-foot">ECW Software Copyright ©{{ now()->year }}</p>
</x-layouts.app>
