<?php

namespace Modules\AccessControl\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\AccessControl\Models\MainRole;

/**
 * @extends Factory<MainRole>
 */
class MainRoleFactory extends Factory
{
    protected $model = MainRole::class;

    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->lexify('??????'));

        return [
            'code' => $code,
            'name' => fake()->unique()->words(2, true),
        ];
    }
}
