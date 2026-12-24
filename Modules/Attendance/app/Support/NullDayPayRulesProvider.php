<?php

namespace Modules\Attendance\Support;

use Modules\Attendance\Contracts\DayPayRulesProvider;
use Modules\Attendance\Timecards\DayPayRules;
use Modules\CoreHr\Models\Employment;

final class NullDayPayRulesProvider implements DayPayRulesProvider
{
    public function forEmployment(Employment $employment, string $workDate): ?DayPayRules
    {
        return null;
    }
}
