<?php

namespace Modules\Attendance\Contracts;

use Modules\Attendance\Timecards\DayPayRules;
use Modules\CoreHr\Models\Employment;

interface DayPayRulesProvider
{
    public function forEmployment(Employment $employment, string $workDate): ?DayPayRules;
}
