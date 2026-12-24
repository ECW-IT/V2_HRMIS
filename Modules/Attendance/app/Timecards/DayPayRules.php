<?php

namespace Modules\Attendance\Timecards;

final readonly class DayPayRules
{
    public function __construct(
        public ?int $halfDayLateMinutes = null,
        public ?int $lateCapMinutes = null,
        public ?int $otGraceMinutes = null,
    ) {}
}
