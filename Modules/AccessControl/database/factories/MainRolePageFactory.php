<?php

namespace Modules\AccessControl\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\AccessControl\Models\MainRole;
use Modules\AccessControl\Models\MainRolePage;

/**
 * @extends Factory<MainRolePage>
 */
class MainRolePageFactory extends Factory
{
    protected $model = MainRolePage::class;

    public function definition(): array
    {
        return [
            'main_role_id' => MainRole::factory(),
            'page_key' => 'employees.list',
        ];
    }
}
