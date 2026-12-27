<?php

namespace Modules\AccessControl\Support;

/**
 * Pages that can be granted as full access or view-only partial access.
 *
 * @phpstan-type PageDefinition array{
 *     key: string,
 *     label: string,
 *     module: string,
 *     group: string,
 *     nav: string,
 *     view: bool,
 *     parent: string|null,
 *     partial: list<string>,
 *     full: list<string>
 * }
 */
final class PagePermissionCatalog
{
    public const MODULE_HRM = 'hrm';

    public const MODULE_PAYROLL = 'payroll';

    public const MODULE_ATTENDANCE = 'attendance';

    public const MODULE_APPROVAL = 'approval';

    /**
     * @return list<array{key: string, label: string, pages: list<PageDefinition>}>
     */
    public static function modules(): array
    {
        $grouped = [
            self::MODULE_HRM => ['key' => self::MODULE_HRM, 'label' => 'HRM', 'pages' => []],
            self::MODULE_ATTENDANCE => ['key' => self::MODULE_ATTENDANCE, 'label' => 'Attendance', 'pages' => []],
            self::MODULE_PAYROLL => ['key' => self::MODULE_PAYROLL, 'label' => 'Payroll', 'pages' => []],
            self::MODULE_APPROVAL => ['key' => self::MODULE_APPROVAL, 'label' => 'Approval', 'pages' => []],
        ];

        foreach (self::pages() as $page) {
            $grouped[$page['module']]['pages'][] = $page;
        }

        return array_values($grouped);
    }

    /**
     * @return list<array{key: string, label: string, pages: list<PageDefinition>}>
     */
    public static function viewModules(): array
    {
        $grouped = [
            self::MODULE_HRM => ['key' => self::MODULE_HRM, 'label' => 'HRM', 'pages' => []],
            self::MODULE_ATTENDANCE => ['key' => self::MODULE_ATTENDANCE, 'label' => 'Attendance', 'pages' => []],
            self::MODULE_PAYROLL => ['key' => self::MODULE_PAYROLL, 'label' => 'Payroll', 'pages' => []],
            self::MODULE_APPROVAL => ['key' => self::MODULE_APPROVAL, 'label' => 'Approval', 'pages' => []],
        ];

        foreach (self::viewPages() as $page) {
            $grouped[$page['module']]['pages'][] = $page;
        }

        return array_values($grouped);
    }

    /**
     * View pages shown when a main role chooses which screens it can open.
     *
     * @return list<PageDefinition>
     */
    public static function viewPages(): array
    {
        return array_values(array_filter(
            self::pages(),
            fn (array $page): bool => $page['view'],
        ));
    }

    /**
     * @return list<PageDefinition>
     */
    public static function pages(): array
    {
        return [
            self::page('organisation.locations', 'Locations', self::MODULE_HRM, 'Organisation', 'nav.organisation.locations', ['org.view'], ['org.manage']),
            self::page('organisation.units', 'Department break down', self::MODULE_HRM, 'Organisation', 'nav.organisation.units', ['org.view'], ['org.manage']),
            self::page('organisation.designations', 'Designations', self::MODULE_HRM, 'Organisation', 'nav.organisation.designations', ['org.view'], ['org.manage']),
            self::page('organisation.categories', 'Employee categories', self::MODULE_HRM, 'Organisation', 'nav.organisation.categories', ['org.view'], ['org.manage']),
            self::page('organisation.staff-work-categories', 'Office / shop categories', self::MODULE_HRM, 'Organisation', 'nav.organisation.staff-work-categories', ['org.view'], ['org.manage']),

            self::page('employees.list', 'Active employee list', self::MODULE_HRM, 'Employees', 'nav.employees.list', ['employee.view', 'employee.document.view'], ['employee.update', 'employee.exit', 'employee.document.manage', 'employee.create']),
            self::page('employees.resigned', 'Resign list', self::MODULE_HRM, 'Employees', 'nav.employees.resigned', ['employee.view'], ['employee.update']),
            self::page('employees.hire', 'Add employee', self::MODULE_HRM, 'Employees', 'nav.employees.hire', ['employee.view'], ['employee.create'], false, 'employees.list'),
            self::page('employees.readiness', 'Readiness', self::MODULE_HRM, 'Employees', 'nav.employees.readiness', ['employee.view'], []),

            self::page('leave.requests', 'Leave requests', self::MODULE_HRM, 'Leave', 'nav.leave.requests', ['leave.view'], ['leave.request', 'leave.manage']),
            self::page('leave.calendar', 'Leave calendar', self::MODULE_HRM, 'Leave', 'nav.leave.calendar', ['leave.view'], []),
            self::page('leave.roster', 'Leave roster', self::MODULE_HRM, 'Leave', 'nav.leave.roster', ['leave.view'], []),
            self::page('leave.types', 'Leave types', self::MODULE_HRM, 'Leave', 'nav.leave.types', ['leave.view'], ['leave.manage']),
            self::page('leave.policies', 'Leave policies', self::MODULE_HRM, 'Leave', 'nav.leave.policies', ['leave.view'], ['leave.manage']),
            self::page('leave.approvers', 'Leave approvers', self::MODULE_HRM, 'Leave', 'nav.leave.approvers', ['leave.view'], ['leave.manage']),

            self::page('calendar.holidays', 'Holidays', self::MODULE_HRM, 'Calendar', 'nav.calendar.holidays', ['org.view'], ['calendar.manage']),
            self::page('calendar.periods', 'Pay periods', self::MODULE_HRM, 'Calendar', 'nav.calendar.periods', ['org.view'], ['period.manage']),
            self::page('calendar.expected-days', 'Expected days', self::MODULE_HRM, 'Calendar', 'nav.calendar.expected-days', ['org.view'], ['period.manage']),

            self::page('approvals.index', 'Approvals', self::MODULE_APPROVAL, 'Approvals', 'nav.approvals.index', [], ['approval.act']),

            self::page('reports.home', 'Reports home', self::MODULE_HRM, 'Reports', 'nav.reports.home', [], []),
            self::page('reports.employees', 'Employee reports', self::MODULE_HRM, 'Reports', 'nav.reports.employees', ['employee.view'], []),

            self::page('settings.banks', 'Banks', self::MODULE_HRM, 'Settings', 'nav.settings.banks', ['settings.view'], ['settings.manage']),
            self::page('settings.bank-branches', 'Bank branches', self::MODULE_HRM, 'Settings', 'nav.settings.bank-branches', ['settings.view'], ['settings.manage']),
            self::page('settings.document-types', 'Document types', self::MODULE_HRM, 'Settings', 'nav.settings.document-types', ['settings.view'], ['settings.manage']),

            self::page('access-control.users', 'User account', self::MODULE_HRM, 'Access control', 'nav.access-control.users', ['access-control.view'], ['access-control.manage']),
            self::page('access-control.roles', 'Role', self::MODULE_HRM, 'Access control', 'nav.access-control.roles', ['access-control.view'], ['access-control.manage']),
            self::page('access-control.permissions', 'Permission', self::MODULE_HRM, 'Access control', 'nav.access-control.permissions', ['access-control.view'], ['access-control.manage']),
            self::page('access-control.audit', 'Audit', self::MODULE_HRM, 'Access control', 'nav.access-control.audit', ['audit.view'], []),

            self::page('payroll.pay-runs', 'Pay runs', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.pay-runs', ['payroll.view'], ['payrun.manage', 'payrun.approve', 'payrun.lock', 'payrun.override', 'payroll.export']),
            self::page('payroll.components', 'Pay components', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.components', ['payroll.view'], ['payroll.config']),
            self::page('payroll.statutory-rates', 'Statutory rates', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.statutory-rates', ['payroll.view'], ['payroll.config']),
            self::page('payroll.tax-slabs', 'Tax slabs', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.tax-slabs', ['payroll.view'], ['payroll.config']),
            self::page('payroll.attendance-tiers', 'Attendance tiers', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.attendance-tiers', ['payroll.view'], ['payroll.config']),
            self::page('payroll.category-pay-rules', 'Category pay rules', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.category-pay-rules', ['payroll.view'], ['payroll.config']),
            self::page('payroll.company-pay-settings', 'Company pay settings', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.company-pay-settings', ['payroll.view'], ['payroll.config']),
            self::page('payroll.pay-group-settings', 'Pay group settings', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.pay-group-settings', ['payroll.view'], ['payroll.config']),
            self::page('payroll.how-calculated', 'How calculated', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.how-calculated', ['payroll.view'], []),
            self::page('payroll.pay-entries', 'Pay entries', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.pay-entries', ['payroll.view'], ['pay-entry.manage']),
            self::page('payroll.compensation', 'Compensation', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.compensation', ['compensation.view'], ['compensation.manage']),
            self::page('payroll.pay-rates', 'Pay rates', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.pay-rates', ['compensation.view'], ['compensation.manage']),
            self::page('payroll.current-earnings', 'Current earnings', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.current-earnings', ['payroll.view'], []),
            self::page('payroll.ytd-openings', 'Year-to-date openings', self::MODULE_PAYROLL, 'Payroll', 'nav.payroll.ytd-openings', ['payroll.view'], ['payroll.config']),
            self::page('payroll.loans', 'Loans', self::MODULE_PAYROLL, 'Loan', 'nav.payroll.loans', ['payroll.view'], ['loan.manage']),
            self::page('payroll.loan-types', 'Loan types', self::MODULE_PAYROLL, 'Loan', 'nav.payroll.loan-types', ['payroll.view'], ['payroll.config']),
            self::page('payroll.advances', 'Salary advances', self::MODULE_PAYROLL, 'Advance', 'nav.payroll.advances', ['payroll.view'], ['advance.manage', 'advance.pay']),
            self::page('payroll.advance-groups', 'Advance groups', self::MODULE_PAYROLL, 'Advance', 'nav.payroll.advance-groups', ['payroll.view'], ['advance.manage', 'advance.pay']),
            self::page('reports.payroll', 'Payroll reports', self::MODULE_PAYROLL, 'Reports', 'nav.reports.payroll', ['payroll.view'], ['payroll.export']),

            self::page('attendance.board', 'Daily board', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.board', ['timecard.view'], ['attendance.adjust', 'ot.approve', 'late.waive']),
            self::page('attendance.incomplete', 'Incomplete attendance', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.incomplete', ['timecard.view'], ['attendance.adjust']),
            self::page('attendance.super-ot-allowance', 'Super OT allowance', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.super-ot-allowance', ['timecard.view'], ['attendance.adjust']),
            self::page('attendance.timecards', 'Timecards', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.timecards', ['timecard.view'], ['attendance.adjust', 'ot.approve', 'late.waive']),
            self::page('attendance.exceptions', 'Exceptions', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.exceptions', ['timecard.view'], ['attendance.adjust']),
            self::page('attendance.ot', 'OT approval', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.ot', ['timecard.view'], ['ot.approve']),
            self::page('attendance.late', 'Late review', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.late', ['timecard.view'], ['late.waive']),
            self::page('attendance.month-punches', 'Attendance edit', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.month-punches', ['attendance.punch.view'], ['attendance.adjust']),
            self::page('attendance.period-summary', 'Period summary', self::MODULE_ATTENDANCE, 'Time', 'nav.attendance.period-summary', ['timecard.view'], ['period.override']),
            self::page('attendance.device-groups', 'Device groups', self::MODULE_ATTENDANCE, 'Devices', 'nav.attendance.device-groups', ['attendance.punch.view'], ['attendance.device.manage']),
            self::page('attendance.devices', 'Devices', self::MODULE_ATTENDANCE, 'Devices', 'nav.attendance.devices', ['attendance.punch.view'], ['attendance.device.manage']),
            self::page('attendance.punches', 'Punches', self::MODULE_ATTENDANCE, 'Devices', 'nav.attendance.punches', ['attendance.punch.view'], []),
            self::page('attendance.unresolved', 'Unresolved punches', self::MODULE_ATTENDANCE, 'Devices', 'nav.attendance.unresolved', ['attendance.punch.view'], ['attendance.device.manage']),
            self::page('attendance.shifts', 'Shifts', self::MODULE_ATTENDANCE, 'Shifts', 'nav.attendance.shifts', ['org.view'], ['shift.manage']),
            self::page('attendance.time-profiles', 'Bulk time profiles', self::MODULE_ATTENDANCE, 'Shifts', 'nav.attendance.time-profiles', ['employee.view'], ['employee.update']),
            self::page('attendance.period-shifts', 'Pay month shifts', self::MODULE_ATTENDANCE, 'Shifts', 'nav.attendance.period-shifts', ['employee.view'], ['employee.update']),
            self::page('reports.attendance', 'Attendance reports', self::MODULE_ATTENDANCE, 'Reports', 'nav.reports.attendance', ['timecard.view'], []),
        ];
    }

    /** @return PageDefinition|null */
    public static function find(string $key): ?array
    {
        foreach (self::pages() as $page) {
            if ($page['key'] === $key) {
                return $page;
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function managedPermissions(): array
    {
        $names = [];
        foreach (self::pages() as $page) {
            foreach ([...$page['partial'], ...$page['full']] as $permission) {
                $names[$permission] = $permission;
            }
        }

        return array_values($names);
    }

    /**
     * @param  list<string>  $partial
     * @param  list<string>  $fullExtra
     * @return PageDefinition
     */
    private static function page(
        string $key,
        string $label,
        string $module,
        string $group,
        string $nav,
        array $partial,
        array $fullExtra,
        bool $view = true,
        ?string $parent = null,
    ): array {
        $partialPermissions = array_values(array_unique([$nav, ...$partial]));
        $fullPermissions = array_values(array_unique([...$partialPermissions, ...$fullExtra]));

        return [
            'key' => $key,
            'label' => $label,
            'module' => $module,
            'group' => $group,
            'nav' => $nav,
            'view' => $view,
            'parent' => $parent,
            'partial' => $partialPermissions,
            'full' => $fullPermissions,
        ];
    }
}
