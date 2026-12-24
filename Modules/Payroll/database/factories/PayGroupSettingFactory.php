<?php

namespace Modules\Payroll\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Models\PayGroupSetting;

/**
 * @extends Factory<PayGroupSetting>
 */
class PayGroupSettingFactory extends Factory
{
    protected $model = PayGroupSetting::class;

    public function definition(): array
    {
        return [
            'pay_group_id' => PayGroup::factory(),
            'min_full_days' => '25.00',
            'absence_divisor' => 30,
            'extra_day_divisor' => 30,
            'extra_day_multiplier' => '1.50',
            'extra_day_epf_liable' => false,
            'bonus_package_limit' => '350000.00',
            'late_day_divisor' => null,
            'late_hours_per_day' => null,
            'late_hours_per_month' => 240,
            'late_cap_minutes' => 120,
            'late_grace_minutes' => 0,
            'holiday_work_divisor' => 30,
            'ot_hours_divisor' => 240,
            'ot_multiplier' => '1.50',
            'ot_grace_minutes' => 30,
            'half_day_late_minutes' => 120,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ];
    }
}
