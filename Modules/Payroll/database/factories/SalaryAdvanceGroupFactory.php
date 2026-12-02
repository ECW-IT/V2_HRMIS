<?php

namespace Modules\Payroll\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Calendar\Models\PayPeriod;
use Modules\Payroll\Enums\AdvanceGroupStatus;
use Modules\Payroll\Models\SalaryAdvanceGroup;

/**
 * @extends Factory<SalaryAdvanceGroup>
 */
class SalaryAdvanceGroupFactory extends Factory
{
    protected $model = SalaryAdvanceGroup::class;

    public function definition(): array
    {
        $period = PayPeriod::factory()->create();
        $scheduled = sprintf('%04d-%02d-10', $period->year, $period->month);

        return [
            'company_id' => $period->company_id,
            'pay_period_id' => $period->id,
            'scheduled_date' => $scheduled,
            'name' => sprintf('%04d-%02d advance %s', $period->year, $period->month, $scheduled),
            'code' => sprintf('%04d%02d-%s', $period->year, $period->month, str_replace('-', '', $scheduled)),
            'percentage' => '50.00',
            'status' => AdvanceGroupStatus::OPEN,
            'remarks' => null,
            'created_by' => User::factory(),
        ];
    }
}
