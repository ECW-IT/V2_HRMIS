<?php

namespace Modules\Payroll\Support;

use Modules\Attendance\Contracts\DayPayRulesProvider;
use Modules\Attendance\Timecards\DayPayRules;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Services\PayGroupResolver;
use Modules\Payroll\Services\PayRuleService;

final class PayrollDayPayRulesProvider implements DayPayRulesProvider
{
    public function __construct(
        private readonly PayGroupResolver $payGroups,
        private readonly PayRuleService $payRules,
    ) {}

    public function forEmployment(Employment $employment, string $workDate): ?DayPayRules
    {
        $group = $this->payGroups->tryResolve($employment, $workDate);
        if ($group === null) {
            return null;
        }

        $setting = $this->payRules->payGroupSetting($group, $workDate);
        if ($setting === null) {
            return null;
        }

        return new DayPayRules(
            halfDayLateMinutes: (int) $setting->half_day_late_minutes,
            lateCapMinutes: (int) $setting->late_cap_minutes,
            otGraceMinutes: (int) $setting->ot_grace_minutes,
        );
    }
}
