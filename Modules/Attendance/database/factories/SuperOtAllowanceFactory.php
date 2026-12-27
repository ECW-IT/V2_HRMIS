<?php

namespace Modules\Attendance\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Attendance\Models\SuperOtAllowance;
use Modules\Organisation\Models\Company;

/**
 * @extends Factory<SuperOtAllowance>
 */
class SuperOtAllowanceFactory extends Factory
{
    protected $model = SuperOtAllowance::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'effective_from' => null,
            'effective_to' => null,
            'is_active' => false,
        ];
    }
}
