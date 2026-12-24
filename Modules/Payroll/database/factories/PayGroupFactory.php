<?php

namespace Modules\Payroll\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Payroll\Models\PayGroup;

/**
 * @extends Factory<PayGroup>
 */
class PayGroupFactory extends Factory
{
    protected $model = PayGroup::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('PG???')),
            'name' => fake()->unique()->words(2, true),
            'is_active' => true,
        ];
    }
}
