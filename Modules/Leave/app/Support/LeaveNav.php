<?php

namespace Modules\Leave\Support;

final class LeaveNav
{
    /**
     * Top bar: Leave screens.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        return [
            self::group('🏖️', 'Leave', [
                self::child('Leave requests', 'leave.requests.index', 'leave-requests', $active),
                self::child('Leave calendar', 'leave.calendar', 'leave-calendar', $active),
                self::child('Leave roster', 'leave.roster', 'leave-roster', $active),
                self::child('Leave types', 'leave.types.index', 'leave-types', $active),
                self::child('Leave policies', 'leave.policies.index', 'leave-policies', $active),
                self::child('Leave approvers', 'leave.approvers.index', 'leave-approvers', $active),
            ]),
        ];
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
