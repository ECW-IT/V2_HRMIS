<?php

namespace Modules\Attendance\Support;

use Modules\Attendance\Contracts\LeaveDayProvider;

final class NullLeaveDayProvider implements LeaveDayProvider
{
    public function forDay(int $employmentId, string $date): ?array
    {
        return null;
    }

    /** @param  list<int>  $employmentIds */
    public function primeDay(array $employmentIds, string $date): void
    {
        // Attendance tests bind this provider and do not load leave rows.
    }
}
