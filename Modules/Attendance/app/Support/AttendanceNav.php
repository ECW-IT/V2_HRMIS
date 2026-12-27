<?php

namespace Modules\Attendance\Support;

use Modules\AccessControl\Support\NavPermissionCatalog;

final class AttendanceNav
{
    /**
     * Top bar: Time screens as links; Devices and Shifts as dropdowns.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $items = [];

        // Time screens sit as top-bar links (not a dropdown).
        foreach ([
            NavPermissionCatalog::allows('nav.attendance.board')
                ? self::child('Attendance Board', 'attendance.board', 'board', $active) : null,
            NavPermissionCatalog::allows('nav.attendance.incomplete')
                ? self::child('Incomplete attendance', 'attendance.incomplete', 'incomplete', $active) : null,
            NavPermissionCatalog::allows('nav.attendance.super-ot-allowance')
                ? self::child('Super OT allowance', 'attendance.super-ot-allowance', 'super-ot-allowance', $active) : null,
            // NavPermissionCatalog::allows('nav.attendance.exceptions')
            //     ? self::child('Exceptions', 'attendance.exceptions', 'exceptions', $active) : null,
            // NavPermissionCatalog::allows('nav.attendance.ot')
            //     ? self::child('OT approval', 'attendance.ot', 'ot', $active) : null,
            // NavPermissionCatalog::allows('nav.attendance.late')
            //     ? self::child('Late review', 'attendance.late', 'late', $active) : null,
            NavPermissionCatalog::allows('nav.attendance.month-punches')
                ? self::child('Attendance Edit', 'attendance.punches.month', 'month-punches', $active) : null,
            NavPermissionCatalog::allows('nav.attendance.period-summary')
                ? self::child('Period summary', 'attendance.period-summary', 'period-summary', $active) : null,
        ] as $child) {
            if ($child !== null) {
                $items[] = $child;
            }
        }

        // $devices = array_values(array_filter([
        //     NavPermissionCatalog::allows('nav.attendance.device-groups')
        //         ? self::child('Device groups', 'attendance.device-groups.index', 'device-groups', $active) : null,
        //     NavPermissionCatalog::allows('nav.attendance.devices')
        //         ? self::child('Devices', 'attendance.devices.index', 'devices', $active) : null,
        //     // NavPermissionCatalog::allows('nav.attendance.punches')
        //     //     ? self::child('Punches', 'attendance.punches.index', 'punches', $active) : null,
        //     // NavPermissionCatalog::allows('nav.attendance.unresolved')
        //     //     ? self::child('Unresolved punches', 'attendance.unresolved.index', 'unresolved', $active) : null,
        // ]));
        // if ($devices !== []) {
        //     $items[] = self::group('🖥️', 'Devices', $devices);
        // }

        $shifts = array_values(array_filter([
            NavPermissionCatalog::allows('nav.attendance.shifts')
                ? self::child('Shifts', 'attendance.shifts.index', 'shifts', $active) : null,
            // NavPermissionCatalog::allows('nav.attendance.time-profiles')
            //     ? self::child('Bulk time profiles', 'attendance.time-profiles.bulk', 'time-profiles', $active) : null,
            // NavPermissionCatalog::allows('nav.attendance.period-shifts')
            //     ? self::child('Pay month shifts', 'attendance.period-shifts.index', 'period-shifts', $active) : null,
        ]));
        if ($shifts !== []) {
            $items[] = self::group('🕐', 'Shifts', $shifts);
        }

        return $items;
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
