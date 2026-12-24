<?php

namespace Modules\Payroll\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Models\PayGroupSetting;

class PayGroupSeeder extends Seeder
{
    private const FROM = '2026-01-01';

    public function run(): void
    {
        $groups = [
            'WAGES_BOARD' => [
                'name' => 'Wages Board',
                'absence_divisor' => 26,
                'extra_day_divisor' => 26,
                'extra_day_epf_liable' => true,
                'bonus_package_limit' => null,
                'late_day_divisor' => 26,
                'late_hours_per_day' => 8,
                'late_hours_per_month' => null,
                'holiday_work_divisor' => 26,
                'ot_hours_divisor' => 200,
            ],
            'SHOP_OFFICE' => [
                'name' => 'Shop and Office',
                'absence_divisor' => 30,
                'extra_day_divisor' => 30,
                'extra_day_epf_liable' => false,
                'bonus_package_limit' => '350000.00',
                'late_day_divisor' => null,
                'late_hours_per_day' => null,
                'late_hours_per_month' => 240,
                'holiday_work_divisor' => 30,
                'ot_hours_divisor' => 240,
            ],
            'EXECUTIVE' => [
                'name' => 'Executive and above',
                'absence_divisor' => 30,
                'extra_day_divisor' => 30,
                'extra_day_epf_liable' => false,
                'bonus_package_limit' => '350000.00',
                'late_day_divisor' => null,
                'late_hours_per_day' => null,
                'late_hours_per_month' => 240,
                'holiday_work_divisor' => 30,
                'ot_hours_divisor' => 240,
            ],
        ];

        foreach ($groups as $code => $row) {
            $group = PayGroup::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $row['name'], 'is_active' => true],
            );

            $setting = PayGroupSetting::query()
                ->where('pay_group_id', $group->id)
                ->whereDate('effective_from', self::FROM)
                ->first();

            $extraDay = [
                'extra_day_divisor' => $row['extra_day_divisor'],
                'extra_day_multiplier' => '1.50',
                'extra_day_epf_liable' => $row['extra_day_epf_liable'],
                'bonus_package_limit' => $row['bonus_package_limit'],
            ];

            if ($setting === null) {
                PayGroupSetting::query()->create([
                    'pay_group_id' => $group->id,
                    'min_full_days' => '25.00',
                    'absence_divisor' => $row['absence_divisor'],
                    ...$extraDay,
                    'late_day_divisor' => $row['late_day_divisor'],
                    'late_hours_per_day' => $row['late_hours_per_day'],
                    'late_hours_per_month' => $row['late_hours_per_month'],
                    'late_cap_minutes' => 120,
                    'late_grace_minutes' => 0,
                    'holiday_work_divisor' => $row['holiday_work_divisor'],
                    'ot_hours_divisor' => $row['ot_hours_divisor'],
                    'ot_multiplier' => '1.50',
                    'ot_grace_minutes' => 30,
                    'half_day_late_minutes' => 120,
                    'effective_from' => self::FROM,
                    'effective_to' => null,
                ]);

                continue;
            }

            $setting->update($extraDay);
        }
    }
}
