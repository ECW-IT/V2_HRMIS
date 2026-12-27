<?php

namespace Modules\AccessControl\Support;

use Illuminate\Support\Facades\Route;

/**
 * One assignable permission per navbar / module-launcher tab.
 *
 * @phpstan-type NavPermission array{permission: string, label: string}
 * @phpstan-type NavGroup array{key: string, label: string, items: list<NavPermission>}
 */
final class NavPermissionCatalog
{
    /**
     * @return list<NavGroup>
     */
    public static function groups(): array
    {
        return [
            [
                'key' => 'access-control',
                'label' => 'Access control',
                'items' => [
                    ['permission' => 'nav.access-control.users', 'label' => 'User account'],
                    ['permission' => 'nav.access-control.roles', 'label' => 'Role'],
                    ['permission' => 'nav.access-control.permissions', 'label' => 'Permission'],
                    ['permission' => 'nav.access-control.audit', 'label' => 'Audit'],
                ],
            ],
            [
                'key' => 'organisation',
                'label' => 'Organisation',
                'items' => [
                    ['permission' => 'nav.organisation.companies', 'label' => 'Companies'],
                    ['permission' => 'nav.organisation.locations', 'label' => 'Locations'],
                    ['permission' => 'nav.organisation.units', 'label' => 'Department break down'],
                    ['permission' => 'nav.organisation.designations', 'label' => 'Designations'],
                    ['permission' => 'nav.organisation.categories', 'label' => 'Employee categories'],
                    ['permission' => 'nav.organisation.staff-work-categories', 'label' => 'Office / shop categories'],
                ],
            ],
            [
                'key' => 'employees',
                'label' => 'Employees',
                'items' => [
                    ['permission' => 'nav.employees.list', 'label' => 'Employees'],
                    ['permission' => 'nav.employees.resigned', 'label' => 'Resigned'],
                    ['permission' => 'nav.employees.hire', 'label' => 'Add employee'],
                    ['permission' => 'nav.employees.readiness', 'label' => 'Readiness'],
                ],
            ],
            [
                'key' => 'attendance',
                'label' => 'Attendance',
                'items' => [
                    ['permission' => 'nav.attendance.board', 'label' => 'Daily board'],
                    ['permission' => 'nav.attendance.incomplete', 'label' => 'Incomplete attendance'],
                    ['permission' => 'nav.attendance.super-ot-allowance', 'label' => 'Super OT allowance'],
                    ['permission' => 'nav.attendance.timecards', 'label' => 'Timecards'],
                    ['permission' => 'nav.attendance.exceptions', 'label' => 'Exceptions'],
                    ['permission' => 'nav.attendance.ot', 'label' => 'OT approval'],
                    ['permission' => 'nav.attendance.late', 'label' => 'Late review'],
                    ['permission' => 'nav.attendance.month-punches', 'label' => 'Month entry'],
                    ['permission' => 'nav.attendance.period-close', 'label' => 'Period close'],
                    ['permission' => 'nav.attendance.period-summary', 'label' => 'Period summary'],
                    ['permission' => 'nav.attendance.device-groups', 'label' => 'Device groups'],
                    ['permission' => 'nav.attendance.devices', 'label' => 'Devices'],
                    ['permission' => 'nav.attendance.punches', 'label' => 'Punches'],
                    ['permission' => 'nav.attendance.unresolved', 'label' => 'Unresolved punches'],
                    ['permission' => 'nav.attendance.shifts', 'label' => 'Shifts'],
                    ['permission' => 'nav.attendance.time-profiles', 'label' => 'Bulk time profiles'],
                    ['permission' => 'nav.attendance.period-shifts', 'label' => 'Pay month shifts'],
                ],
            ],
            [
                'key' => 'leave',
                'label' => 'Leave',
                'items' => [
                    ['permission' => 'nav.leave.requests', 'label' => 'Leave requests'],
                    ['permission' => 'nav.leave.calendar', 'label' => 'Leave calendar'],
                    ['permission' => 'nav.leave.roster', 'label' => 'Leave roster'],
                    ['permission' => 'nav.leave.types', 'label' => 'Leave types'],
                    ['permission' => 'nav.leave.policies', 'label' => 'Leave policies'],
                    ['permission' => 'nav.leave.approvers', 'label' => 'Leave approvers'],
                ],
            ],
            [
                'key' => 'calendar',
                'label' => 'Calendar',
                'items' => [
                    ['permission' => 'nav.calendar.holidays', 'label' => 'Holidays'],
                    ['permission' => 'nav.calendar.periods', 'label' => 'Pay periods'],
                    ['permission' => 'nav.calendar.expected-days', 'label' => 'Expected days'],
                ],
            ],
            [
                'key' => 'payroll',
                'label' => 'Payroll',
                'items' => [
                    ['permission' => 'nav.payroll.pay-runs', 'label' => 'Pay runs'],
                    ['permission' => 'nav.payroll.components', 'label' => 'Pay components'],
                    ['permission' => 'nav.payroll.statutory-rates', 'label' => 'Statutory rates'],
                    ['permission' => 'nav.payroll.tax-slabs', 'label' => 'Tax slabs'],
                    ['permission' => 'nav.payroll.attendance-tiers', 'label' => 'Attendance tiers'],
                    ['permission' => 'nav.payroll.category-pay-rules', 'label' => 'Category pay rules'],
                    ['permission' => 'nav.payroll.company-pay-settings', 'label' => 'Company pay settings'],
                    ['permission' => 'nav.payroll.pay-group-settings', 'label' => 'Pay group settings'],
                    ['permission' => 'nav.payroll.how-calculated', 'label' => 'How calculated'],
                    ['permission' => 'nav.payroll.pay-entries', 'label' => 'Pay entries'],
                    ['permission' => 'nav.payroll.compensation', 'label' => 'Compensation'],
                    ['permission' => 'nav.payroll.pay-rates', 'label' => 'Pay rates'],
                    ['permission' => 'nav.payroll.current-earnings', 'label' => 'Current earnings'],
                    ['permission' => 'nav.payroll.ytd-openings', 'label' => 'Year-to-date openings'],
                    ['permission' => 'nav.payroll.loans', 'label' => 'Loans'],
                    ['permission' => 'nav.payroll.loan-types', 'label' => 'Loan types'],
                    ['permission' => 'nav.payroll.advances', 'label' => 'Salary advances'],
                    ['permission' => 'nav.payroll.advance-groups', 'label' => 'Advance groups'],
                ],
            ],
            [
                'key' => 'approvals',
                'label' => 'Approvals',
                'items' => [
                    ['permission' => 'nav.approvals.index', 'label' => 'Approvals'],
                ],
            ],
            [
                'key' => 'reports',
                'label' => 'Reports',
                'items' => [
                    ['permission' => 'nav.reports.home', 'label' => 'Reports home'],
                    ['permission' => 'nav.reports.attendance', 'label' => 'Attendance reports'],
                    ['permission' => 'nav.reports.employees', 'label' => 'Employee reports'],
                    ['permission' => 'nav.reports.payroll', 'label' => 'Payroll reports'],
                ],
            ],
            [
                'key' => 'settings',
                'label' => 'Settings',
                'items' => [
                    ['permission' => 'nav.settings.banks', 'label' => 'Banks'],
                    ['permission' => 'nav.settings.bank-branches', 'label' => 'Bank branches'],
                    ['permission' => 'nav.settings.document-types', 'label' => 'Document types'],
                ],
            ],
        ];
    }

    /** @return list<string> */
    public static function permissions(): array
    {
        $names = [];
        foreach (self::groups() as $group) {
            foreach ($group['items'] as $item) {
                $names[] = $item['permission'];
            }
        }

        return $names;
    }

    /** @return array<string, string> permission => label */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::groups() as $group) {
            foreach ($group['items'] as $item) {
                $labels[$item['permission']] = $item['label'];
            }
        }

        return $labels;
    }

    public static function allows(string $permission): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can($permission);
    }

    /** True when the user may see the module launcher tile (any tab in the group). */
    public static function canSeeModule(string $groupKey): bool
    {
        $user = auth()->user();
        if ($user === null) {
            return false;
        }

        foreach (self::groups() as $group) {
            if ($group['key'] !== $groupKey) {
                continue;
            }

            foreach ($group['items'] as $item) {
                if ($user->can($item['permission'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * First route the user may open for a module launcher tile.
     *
     * @param  array<string, string>  $permissionToRoute
     */
    public static function firstRoute(array $permissionToRoute): ?string
    {
        $user = auth()->user();
        if ($user === null) {
            return null;
        }

        foreach ($permissionToRoute as $permission => $routeName) {
            if (! $user->can($permission)) {
                continue;
            }
            if (! Route::has($routeName)) {
                continue;
            }

            return $routeName;
        }

        return null;
    }
}
