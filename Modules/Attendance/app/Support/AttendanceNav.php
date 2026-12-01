<?php

namespace Modules\Attendance\Support;

final class AttendanceNav
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $canLeave = auth()->user()?->can('leave.view') ?? false;

        $screens = [
            'board',
            'exceptions',
            'ot',
            'late',
            'leave-requests',
            'leave-calendar',
            'leave-roster',
            'period-close',
            'period-summary',
            'timecards',
        ];

        $timeChildren = [
            ['label' => 'Daily board', 'route' => route('attendance.board')],
            ['label' => 'Timecards', 'route' => route('attendance.timecards.index')],
            ['label' => 'Exceptions', 'route' => route('attendance.exceptions')],
            ['label' => 'OT approval', 'route' => route('attendance.ot')],
            ['label' => 'Late review', 'route' => route('attendance.late')],
        ];

        if ($canLeave) {
            $timeChildren[] = ['label' => 'Leave requests', 'route' => route('leave.requests.index')];
            $timeChildren[] = ['label' => 'Leave calendar', 'route' => route('leave.calendar')];
            $timeChildren[] = ['label' => 'Leave roster', 'route' => route('leave.roster')];
        }

        $timeChildren[] = ['label' => 'Period close', 'route' => route('attendance.period-close')];
        $timeChildren[] = ['label' => 'Period summary', 'route' => route('attendance.period-summary')];

        $items = [
            [
                'icon' => '⏱️',
                'label' => 'Time & Leave',
                'active' => in_array($active, $screens, true),
                'children' => $timeChildren,
            ],
            [
                'icon' => '🕐',
                'label' => 'Shifts',
                'route' => route('attendance.shifts.index'),
                'active' => $active === 'shifts',
            ],
            [
                'icon' => '📋',
                'label' => 'Bulk time profiles',
                'route' => route('attendance.time-profiles.bulk'),
                'active' => $active === 'time-profiles',
            ],
            [
                'icon' => '📆',
                'label' => 'Pay month shifts',
                'route' => route('attendance.period-shifts.index'),
                'active' => $active === 'period-shifts',
            ],
            [
                'icon' => '🏷️',
                'label' => 'Device groups',
                'route' => route('attendance.device-groups.index'),
                'active' => $active === 'device-groups',
            ],
            [
                'icon' => '🖥️',
                'label' => 'Devices',
                'route' => route('attendance.devices.index'),
                'active' => $active === 'devices',
            ],
            [
                'icon' => '👆',
                'label' => 'Punches',
                'route' => route('attendance.punches.index'),
                'active' => $active === 'punches',
            ],
            [
                'icon' => '📅',
                'label' => 'Month entry',
                'route' => route('attendance.punches.month'),
                'active' => $active === 'month-punches',
            ],
            [
                'icon' => '⚠️',
                'label' => 'Unresolved punches',
                'route' => route('attendance.unresolved.index'),
                'active' => $active === 'unresolved',
            ],
        ];

        if ($canLeave) {
            $items[] = [
                'icon' => '🏖️',
                'label' => 'Leave types',
                'route' => route('leave.types.index'),
                'active' => $active === 'leave-types',
            ];
            $items[] = [
                'icon' => '📜',
                'label' => 'Leave policies',
                'route' => route('leave.policies.index'),
                'active' => $active === 'leave-policies',
            ];
            $items[] = [
                'icon' => '✅',
                'label' => 'Leave approvers',
                'route' => route('leave.approvers.index'),
                'active' => $active === 'leave-approvers',
            ];
        }

        return $items;
    }
}
