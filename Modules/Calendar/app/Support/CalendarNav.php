<?php

namespace Modules\Calendar\Support;

use Modules\AccessControl\Support\NavPermissionCatalog;

final class CalendarNav
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $items = [];

        if (NavPermissionCatalog::allows('nav.calendar.holidays')) {
            $items[] = [
                'icon' => '🎉',
                'label' => 'Holidays',
                'route' => route('calendar.holidays.index'),
                'active' => $active === 'holidays',
            ];
        }

        if (NavPermissionCatalog::allows('nav.calendar.periods')) {
            $items[] = [
                'icon' => '📆',
                'label' => 'Pay periods',
                'route' => route('calendar.periods.index'),
                'active' => $active === 'periods',
            ];
        }

        if (NavPermissionCatalog::allows('nav.calendar.expected-days')) {
            $items[] = [
                'icon' => '📅',
                'label' => 'Expected days',
                'route' => route('calendar.expected-days.index'),
                'active' => $active === 'expected-days',
            ];
        }

        return $items;
    }
}
