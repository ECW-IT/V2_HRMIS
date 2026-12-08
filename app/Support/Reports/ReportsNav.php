<?php

namespace App\Support\Reports;

use Modules\AccessControl\Support\NavPermissionCatalog;

final class ReportsNav
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $items = [];

        if (NavPermissionCatalog::allows('nav.reports.attendance')) {
            $items[] = [
                'icon' => '⏱️',
                'label' => 'Attendance reports',
                'route' => route('reports.attendance'),
                'active' => $active === 'attendance',
            ];
        }

        if (NavPermissionCatalog::allows('nav.reports.employees')) {
            $items[] = [
                'icon' => '👥',
                'label' => 'Employee reports',
                'route' => route('reports.employees'),
                'active' => $active === 'employees',
            ];
        }

        if (NavPermissionCatalog::allows('nav.reports.payroll')) {
            $items[] = [
                'icon' => '💰',
                'label' => 'Payroll reports',
                'route' => route('reports.payroll'),
                'active' => $active === 'payroll',
            ];
        }

        return $items;
    }
}
