<?php

namespace Modules\Payroll\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Organisation\Models\Company;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Enums\PayRateStatus;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRate;

/**
 * @extends Factory<PayRate>
 */
class PayRateFactory extends Factory
{
    protected $model = PayRate::class;

    public function definition(): array
    {
        $company = Company::factory()->create();
        $component = PayComponent::query()->where('code', 'HOSTEL')->first()
            ?? PayComponent::factory()->create([
                'code' => 'HOSTEL',
                'name' => 'Hostel',
                'kind' => ComponentKind::DEDUCTION,
                'method' => CalcMethod::FIXED,
                'is_active' => true,
            ]);

        return [
            'company_id' => $company->id,
            'pay_component_id' => $component->id,
            'amount' => '2000.00',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'status' => PayRateStatus::ACTIVE,
            'remark' => null,
        ];
    }
}
