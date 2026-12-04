<?php

namespace Modules\Attendance\Support;

final class AttendanceNav
{
    /**
     * Top bar: Time, Devices, and Shifts.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        return [
            self::group('⏱️', 'Time', [
                self::child('Daily board', 'attendance.board', 'board', $active),
                self::child('Timecards', 'attendance.timecards.index', 'timecards', $active),
                self::child('Exceptions', 'attendance.exceptions', 'exceptions', $active),
                self::child('OT approval', 'attendance.ot', 'ot', $active),
                self::child('Late review', 'attendance.late', 'late', $active),
                self::child('Month entry', 'attendance.punches.month', 'month-punches', $active),
                self::child('Period close', 'attendance.period-close', 'period-close', $active),
                self::child('Period summary', 'attendance.period-summary', 'period-summary', $active),
            ]),
            self::group('🖥️', 'Devices', [
                self::child('Device groups', 'attendance.device-groups.index', 'device-groups', $active),
                self::child('Devices', 'attendance.devices.index', 'devices', $active),
                self::child('Punches', 'attendance.punches.index', 'punches', $active),
                self::child('Unresolved punches', 'attendance.unresolved.index', 'unresolved', $active),
            ]),
            self::group('🕐', 'Shifts', [
                self::child('Shifts', 'attendance.shifts.index', 'shifts', $active),
                self::child('Bulk time profiles', 'attendance.time-profiles.bulk', 'time-profiles', $active),
                self::child('Pay month shifts', 'attendance.period-shifts.index', 'period-shifts', $active),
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
