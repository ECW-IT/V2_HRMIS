<?php

namespace Modules\Leave\Support;

use Modules\AccessControl\Support\NavPermissionCatalog;

final class LeaveNav
{
    /**
     * Top bar: Leave screens.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $children = array_values(array_filter([
            NavPermissionCatalog::allows('nav.leave.requests')
                ? self::child('Leave requests', 'leave.requests.index', 'leave-requests', $active) : null,
            NavPermissionCatalog::allows('nav.leave.calendar')
                ? self::child('Leave calendar', 'leave.calendar', 'leave-calendar', $active) : null,
            NavPermissionCatalog::allows('nav.leave.roster')
                ? self::child('Leave roster', 'leave.roster', 'leave-roster', $active) : null,
            NavPermissionCatalog::allows('nav.leave.types')
                ? self::child('Leave types', 'leave.types.index', 'leave-types', $active) : null,
            NavPermissionCatalog::allows('nav.leave.policies')
                ? self::child('Leave policies', 'leave.policies.index', 'leave-policies', $active) : null,
            NavPermissionCatalog::allows('nav.leave.approvers')
                ? self::child('Leave approvers', 'leave.approvers.index', 'leave-approvers', $active) : null,
        ]));

        if ($children === []) {
            return [];
        }

        return [self::group('🏖️', 'Leave', $children)];
    }

    /**
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private static function group(string $icon, string $label, array $children): array
    {
        $active = false;
        foreach ($children as $child) {
            if (! empty($child['active'])) {
                $active = true;
                break;
            }
        }

        return [
            'icon' => $icon,
            'label' => $label,
            'active' => $active,
            'children' => $children,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function child(string $label, string $route, string $key, string $active): array
    {
        return [
            'label' => $label,
            'route' => route($route),
            'active' => $active === $key,
        ];
    }
}
