<?php

namespace Modules\CoreHr\Support;

use Modules\AccessControl\Support\NavPermissionCatalog;

final class EmployeesNav
{
    /** @return array<int, array<string, mixed>> */
    public static function items(string $active): array
    {
        $items = [];

        if (NavPermissionCatalog::allows('nav.employees.list')) {
            $items[] = [
                'icon' => '👥',
                'label' => 'Employees',
                'route' => route('employees.index'),
                'active' => $active === 'employees',
            ];
        }

        if (NavPermissionCatalog::allows('nav.employees.resigned')) {
            $items[] = [
                'icon' => '📂',
                'label' => 'Resigned',
                'route' => route('employees.resigned'),
                'active' => $active === 'resigned',
            ];
        }

        // if (NavPermissionCatalog::allows('nav.employees.hire')) {
        //     $items[] = [
        //         'icon' => '➕',
        //         'label' => 'Add employee',
        //         'route' => route('employees.create'),
        //         'active' => $active === 'hire',
        //     ];
        // }

        // if (NavPermissionCatalog::allows('nav.employees.readiness')) {
        //     $items[] = [
        //         'icon' => '✅',
        //         'label' => 'Readiness',
        //         'route' => route('employees.readiness'),
        //         'active' => $active === 'readiness',
        //     ];
        // }

        return $items;
    }
}
