<?php

namespace Modules\Attendance\Support;

final class OtHours
{
    public static function display(int $minutes): string
    {
        $minutes = max(0, $minutes);

        return intdiv($minutes, 60).'h '.($minutes % 60).'m';
    }

    public static function displayOrBlank(int $minutes): string
    {
        return $minutes > 0 ? self::display($minutes) : '';
    }
}
