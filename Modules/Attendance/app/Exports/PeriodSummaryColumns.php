<?php

namespace Modules\Attendance\Exports;

final class PeriodSummaryColumns
{
    /** @return list<string> */
    public static function headings(): array
    {
        return [
            'Employee no.',
            'Name',
            'Category',
            'Working days',
            'Paid leave',
            'Paid full days',
            'Extra days',
            'No-pay days',
            'Late minutes',
            'OT hours',
        ];
    }
}
