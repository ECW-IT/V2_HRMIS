<?php

namespace Modules\Payroll\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payroll\Database\Seeders\PayGroupSeeder;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Models\PayGroupSetting;
use Tests\TestCase;

class PayGroupSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_aligns_extra_day_settings_and_is_idempotent(): void
    {
        $expected = [
            'WAGES_BOARD' => [
                'name' => 'Wages Board',
                'extra_day_divisor' => 26,
                'extra_day_multiplier' => '1.50',
                'extra_day_epf_liable' => true,
                'bonus_package_limit' => null,
            ],
            'SHOP_OFFICE' => [
                'name' => 'Shop and Office',
                'extra_day_divisor' => 30,
                'extra_day_multiplier' => '1.50',
                'extra_day_epf_liable' => false,
                'bonus_package_limit' => '350000.00',
            ],
            'EXECUTIVE' => [
                'name' => 'Executive and above',
                'extra_day_divisor' => 30,
                'extra_day_multiplier' => '1.50',
                'extra_day_epf_liable' => false,
                'bonus_package_limit' => '350000.00',
            ],
        ];

        $this->seed(PayGroupSeeder::class);
        $this->assertExtraDaySettings($expected);

        $wages = PayGroup::query()->where('code', 'WAGES_BOARD')->sole();
        $setting = PayGroupSetting::query()
            ->where('pay_group_id', $wages->id)
            ->whereDate('effective_from', '2026-01-01')
            ->whereNull('effective_to')
            ->sole();
        $setting->update([
            'extra_day_divisor' => 30,
            'extra_day_multiplier' => '2.00',
            'extra_day_epf_liable' => false,
            'bonus_package_limit' => '100000.00',
            'min_full_days' => '24.00',
        ]);

        $this->seed(PayGroupSeeder::class);
        $this->assertExtraDaySettings($expected);

        $setting->refresh();
        $this->assertSame('24.00', $setting->min_full_days);
    }

    /**
     * @param  array<string, array{name: string, extra_day_divisor: int, extra_day_multiplier: string, extra_day_epf_liable: bool, bonus_package_limit: ?string}>  $expected
     */
    private function assertExtraDaySettings(array $expected): void
    {
        $this->assertSame(count($expected), PayGroup::query()->count());

        foreach ($expected as $code => $data) {
            $group = PayGroup::query()->where('code', $code)->sole();
            $this->assertSame($data['name'], $group->name);
            $this->assertTrue($group->is_active);

            $setting = PayGroupSetting::query()
                ->where('pay_group_id', $group->id)
                ->whereDate('effective_from', '2026-01-01')
                ->whereNull('effective_to')
                ->sole();

            $this->assertSame($data['extra_day_divisor'], (int) $setting->extra_day_divisor);
            $this->assertSame($data['extra_day_multiplier'], $setting->extra_day_multiplier);
            $this->assertSame($data['extra_day_epf_liable'], (bool) $setting->extra_day_epf_liable);
            $this->assertSame($data['bonus_package_limit'], $setting->bonus_package_limit);
        }
    }
}
