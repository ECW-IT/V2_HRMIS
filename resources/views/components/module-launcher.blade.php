@props([
    'compact' => false,
])

@php
    use Modules\AccessControl\Support\NavPermissionCatalog;

    $modules = [
        [
            'icon' => '🔐',
            'label' => 'Access control',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.access-control.users' => 'access-control.users.index',
                'nav.access-control.roles' => 'access-control.roles.index',
                'nav.access-control.permissions' => 'access-control.permissions.index',
                'nav.access-control.audit' => 'access-control.audit.index',
            ]),
        ],
        [
            'icon' => '🏢',
            'label' => 'Organisation',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.organisation.companies' => 'org.companies.index',
                'nav.organisation.locations' => 'org.locations.index',
                'nav.organisation.units' => 'org.units.index',
                'nav.organisation.designations' => 'org.designations.index',
                'nav.organisation.categories' => 'org.categories.index',
                'nav.organisation.staff-work-categories' => 'org.staff-work-categories.index',
            ]),
        ],
        [
            'icon' => '👥',
            'label' => 'Employees',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.employees.list' => 'employees.index',
                'nav.employees.resigned' => 'employees.resigned',
                'nav.employees.hire' => 'employees.create',
                'nav.employees.readiness' => 'employees.readiness',
            ]),
        ],
        [
            'icon' => '⏱️',
            'label' => 'Attendance',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.attendance.board' => 'attendance.board',
                'nav.attendance.timecards' => 'attendance.timecards.index',
                'nav.attendance.exceptions' => 'attendance.exceptions',
                'nav.attendance.ot' => 'attendance.ot',
                'nav.attendance.punches' => 'attendance.punches.index',
                'nav.attendance.devices' => 'attendance.devices.index',
                'nav.attendance.period-close' => 'attendance.period-close',
                'nav.attendance.shifts' => 'attendance.shifts.index',
                'nav.attendance.time-profiles' => 'attendance.time-profiles.bulk',
            ]),
        ],
        [
            'icon' => '🏖️',
            'label' => 'Leave',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.leave.requests' => 'leave.requests.index',
                'nav.leave.calendar' => 'leave.calendar',
                'nav.leave.roster' => 'leave.roster',
                'nav.leave.types' => 'leave.types.index',
            ]),
        ],
        [
            'icon' => '🗓️',
            'label' => 'Calendar',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.calendar.holidays' => 'calendar.holidays.index',
                'nav.calendar.periods' => 'calendar.periods.index',
                'nav.calendar.expected-days' => 'calendar.expected-days.index',
            ]),
        ],
        [
            'icon' => '💰',
            'label' => 'Payroll',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.payroll.pay-runs' => 'payroll.pay-runs',
                'nav.payroll.components' => 'payroll.components',
                'nav.payroll.pay-entries' => 'payroll.pay-entries',
                'nav.payroll.compensation' => 'payroll.compensation',
                'nav.payroll.pay-rates' => 'payroll.pay-rates',
                'nav.payroll.loans' => 'payroll.loans',
                'nav.payroll.advances' => 'payroll.advances',
                'nav.payroll.ytd-openings' => 'payroll.ytd-openings',
            ]),
        ],
        [
            'icon' => '✅',
            'label' => 'Approvals',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.approvals.index' => 'approvals.index',
            ]),
        ],
        [
            'icon' => '📊',
            'label' => 'Reports',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.reports.home' => 'reports.index',
                'nav.reports.attendance' => 'reports.attendance',
                'nav.reports.employees' => 'reports.employees',
                'nav.reports.payroll' => 'reports.payroll',
            ]),
        ],
        [
            'icon' => '📜',
            'label' => 'Audit',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.access-control.audit' => 'access-control.audit.index',
            ]),
        ],
        [
            'icon' => '⚙️',
            'label' => 'Settings',
            'route' => NavPermissionCatalog::firstRoute([
                'nav.settings.banks' => 'settings.banks.index',
                'nav.settings.bank-branches' => 'settings.bank-branches.index',
                'nav.settings.document-types' => 'settings.document-types.index',
            ]),
        ],
    ];

    $modules = array_values(array_filter(
        $modules,
        static fn (array $module): bool => filled($module['route']),
    ));

    $gridClasses = $compact ? 'grid grid-cols-3 gap-3' : 'grid grid-cols-2 justify-items-start gap-x-6 gap-y-10 sm:grid-cols-4 md:grid-cols-5';
    $itemClasses = $compact ? 'group flex flex-col items-center rounded-lg p-1 text-center' : 'group flex w-full flex-col items-center text-center';
    $iconClasses = $compact
        ? 'flex h-12 w-12 items-center justify-center rounded-lg border text-xl shadow-sm transition-all duration-150'
        : 'flex h-[60px] w-[60px] items-center justify-center rounded-lg border text-2xl shadow-sm transition-all duration-150';
    $labelClasses = $compact ? 'text-center text-[10px] font-medium leading-tight' : 'text-center text-[11px] font-medium leading-tight';
@endphp

<div class="{{ $gridClasses }}">
    @foreach($modules as $module)
        @php
            $active = filled($module['route']) && \Illuminate\Support\Facades\Route::has($module['route']);
        @endphp
        <div class="{{ $itemClasses }}">
            <a
                href="{{ $active ? route($module['route']) : '#' }}"
                @if ($active) wire:navigate @endif
                @class(['flex flex-col items-center gap-1.5', 'pointer-events-none' => ! $active])
            >
                <div @class([
                    $iconClasses,
                    'border-[var(--color-erp-accent)]/30 bg-[var(--color-erp-accent-soft)] group-hover:-translate-y-0.5 group-hover:shadow-md' => $active,
                    'border-gray-100 bg-gray-50 opacity-40 grayscale' => ! $active,
                ])>
                    {{ $module['icon'] }}
                </div>
                <span @class([
                    $labelClasses,
                    'text-slate-700 group-hover:text-[var(--color-erp-accent)]' => $active,
                    'text-gray-400' => ! $active,
                ])>
                    {{ $module['label'] }}
                </span>
            </a>
        </div>
    @endforeach
</div>
