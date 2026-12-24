<?php

namespace Modules\AccessControl\Support;

final class AccessControlNav
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $items = [];

        if (NavPermissionCatalog::allows('nav.access-control.users')) {
            $items[] = [
                'icon' => '👤',
                'label' => 'User account',
                'route' => route('access-control.users.index'),
                'active' => $active === 'users',
            ];
        }

        if (NavPermissionCatalog::allows('nav.access-control.roles')) {
            $items[] = [
                'icon' => '🛡️',
                'label' => 'Role',
                'route' => route('access-control.roles.index'),
                'active' => $active === 'roles',
            ];
        }

        if (NavPermissionCatalog::allows('nav.access-control.permissions')) {
            $items[] = [
                'icon' => '🔑',
                'label' => 'Permission',
                'route' => route('access-control.permissions.index'),
                'active' => $active === 'permissions',
            ];
        }

        if (NavPermissionCatalog::allows('nav.access-control.audit')) {
            $items[] = [
                'icon' => '📑',
                'label' => 'Audit',
                'route' => route('access-control.audit.index'),
                'active' => $active === 'audit',
            ];
        }

        return $items;
    }
}
