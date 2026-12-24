@php
    use Modules\AccessControl\Support\NavPermissionCatalog;

    $user = auth()->user();
    $routeIs = fn (string ...$patterns): bool => request()->routeIs(...$patterns);

    $navModules = [
        [
            'icon' => '🏢',
            'label' => 'Organisation',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.organisation.companies' => 'org.companies.index',
            ]),
            'active' => $routeIs('org.*'),
        ],
        [
            'icon' => '👥',
            'label' => 'HRM',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.employees.list' => 'employees.index',
                'nav.employees.resigned' => 'employees.resigned',
                'nav.employees.hire' => 'employees.create',
                'nav.employees.readiness' => 'employees.readiness',
            ]),
            'active' => $routeIs('employees.*'),
        ],
       
        [
            'icon' => '💰',
            'label' => 'Payroll',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.payroll.pay-runs' => 'payroll.pay-runs',
                'nav.payroll.components' => 'payroll.components',
            ]),
            'active' => $routeIs('payroll.*'),
        ],
        [
            'icon' => '🏖️',
            'label' => 'Leave',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.leave.requests' => 'leave.requests.index',
            ]),
            'active' => $routeIs('leave.*'),
        ],
        [
            'icon' => '⏱️',
            'label' => 'Attendance',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.attendance.board' => 'attendance.board',
                'nav.attendance.timecards' => 'attendance.timecards.index',
            ]),
            'active' => $routeIs('attendance.*'),
        ],
        [
            'icon' => '🗓️',
            'label' => 'Calendar',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.calendar.holidays' => 'calendar.holidays.index',
            ]),
            'active' => $routeIs('calendar.*'),
        ],
        [
            'icon' => '📊',
            'label' => 'Reports',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.reports.home' => 'reports.index',
            ]),
            'active' => $routeIs('reports.*'),
        ],
        [
            'icon' => '✅',
            'label' => 'Approvals',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.approvals.index' => 'approvals.index',
            ]),
            'active' => $routeIs('approvals.*'),
        ],
        [
            'icon' => '🔐',
            'label' => 'Access',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.access-control.users' => 'access-control.users.index',
                'nav.access-control.roles' => 'access-control.roles.index',
                'nav.access-control.permissions' => 'access-control.permissions.index',
            ]),
            'active' => $routeIs('access-control.*'),
        ],
        [
            'icon' => '⚙️',
            'label' => 'Settings',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.settings.banks' => 'settings.banks.index',
            ]),
            'active' => $routeIs('settings.*'),
        ],
    ];

    $navModules = array_values(array_filter(
        $navModules,
        static fn (array $m): bool => filled($m['route']),
    ));

    $onHome = $routeIs('home');

    $approvalCount = 0;
    if ($user && $user->can('nav.approvals.index')) {
        $approvalCount = app(\Modules\Workflow\Services\ApprovalService::class)
            ->pendingFor($user)
            ->map(fn ($request) => $request->groupId())
            ->unique()
            ->count();
    }
@endphp

<aside class="dash-side" style="--shell-bg-image: url('{{ asset('images/shell2.jpg') }}')">
    <div class="dash-side-brand">
        <img src="{{ asset('images/logo-icon.png') }}" alt="" class="dash-side-brand-icon">
        <div class="dash-side-text dash-side-brand-copy">
            <img src="{{ asset('images/edirisingha-logo-clear.png') }}?v=2" alt="Edirisingha" class="dash-side-brand-logo">
            <div class="dash-side-brand-name">ECW HRIS</div>
        </div>
    </div>

    @if ($user)
        <div style="margin:0;display:flex;align-items:center;gap:0.5rem;border-radius:0;background:rgb(255 255 255 / 0.1);padding:0.45rem 0.65rem;">
            <div style="display:flex;height:2rem;width:2rem;flex-shrink:0;align-items:center;justify-content:center;border-radius:999px;background:var(--color-erp-accent);color:#fff;font-size:0.7rem;font-weight:700;">
                {{ $user->initials() }}
            </div>
            <div class="dash-side-text" style="min-width:0;">
                <div style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:0.75rem;font-weight:600;color:#fff;">{{ $user->name }}</div>
            </div>
        </div>
    @endif

    <nav style="flex:1;margin:0;padding:0;display:flex;flex-direction:column;gap:0;overflow:auto;">
        <a href="{{ route('home') }}" wire:navigate class="{{ $onHome ? 'is-active' : '' }}">
            <span>🏠</span><span class="dash-side-text">Dashboard</span>
        </a>
        @foreach ($navModules as $item)
            <a href="{{ route($item['route']) }}" wire:navigate class="{{ ! empty($item['active']) ? 'is-active' : '' }}" style="justify-content:space-between;">
                <span style="display:inline-flex;align-items:center;gap:0.5rem;min-width:0;color:#fff;">
                    <span style="color:#fff;">{{ $item['icon'] }}</span>
                    <span class="dash-side-text">{{ $item['label'] }}</span>
                </span>
                @if ($item['label'] === 'Approvals' && $approvalCount > 0)
                    <span class="dash-side-badge">{{ $approvalCount > 99 ? '99+' : $approvalCount }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <div class="dash-side-text" style="border-top:1px solid rgb(255 255 255 / 0.2);margin:0;padding:0.5rem 0.65rem;font-size:0.6rem;line-height:1.35;color:#fff;">
        Edirisingha Cushion Works (Pvt) Ltd
    </div>
</aside>
