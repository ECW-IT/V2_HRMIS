<?php

namespace App\Support\Reports;

final class ReportsNav
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $items = [];

        if (auth()->user()?->can('timecard.view')) {
            $items[] = [
                'icon' => '⏱️',
                'label' => 'Attendance reports',
                'route' => route('reports.attendance'),
                'active' => $active === 'attendance',
            ];
        }

        if (auth()->user()?->can('employee.view')) {
            $items[] = [
                'icon' => '👥',
                'label' => 'Employee reports',
                'route' => route('reports.employees'),
                'active' => $active === 'employees',
            ];
        }

        if (auth()->user()?->can('payroll.view')) {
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
