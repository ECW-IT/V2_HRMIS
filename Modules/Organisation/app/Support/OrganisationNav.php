<?php

namespace Modules\Organisation\Support;

use Modules\AccessControl\Support\NavPermissionCatalog;

final class OrganisationNav
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $items = [];

        if (NavPermissionCatalog::allows('nav.organisation.companies')) {
            $items[] = [
                'icon' => '🏢',
                'label' => 'Companies',
                'route' => route('org.companies.index'),
                'active' => $active === 'companies',
            ];
        }

        if (NavPermissionCatalog::allows('nav.organisation.locations')) {
            $items[] = [
                'icon' => '📍',
                'label' => 'Locations',
                'route' => route('org.locations.index'),
                'active' => $active === 'locations',
            ];
        }

        if (NavPermissionCatalog::allows('nav.organisation.units')) {
            $items[] = [
                'icon' => '🗂️',
                'label' => 'Department break down',
                'route' => route('org.units.index'),
                'active' => $active === 'units',
            ];
        }

        if (NavPermissionCatalog::allows('nav.organisation.designations')) {
            $items[] = [
                'icon' => '💼',
                'label' => 'Designations',
                'route' => route('org.designations.index'),
                'active' => $active === 'designations',
            ];
        }

        if (NavPermissionCatalog::allows('nav.organisation.categories')) {
            $items[] = [
                'icon' => '🏷️',
                'label' => 'Employee categories',
                'route' => route('org.categories.index'),
                'active' => $active === 'categories',
            ];
        }

        if (NavPermissionCatalog::allows('nav.organisation.staff-work-categories')) {
            $items[] = [
                'icon' => '🏪',
                'label' => 'Office / shop categories',
                'route' => route('org.staff-work-categories.index'),
                'active' => $active === 'staff-work-categories',
            ];
        }

        return $items;
    }
}
