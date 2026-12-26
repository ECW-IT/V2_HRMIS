<?php

namespace Modules\AccessControl\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\AccessControl\Enums\PageAccessLevel;
use Modules\AccessControl\Models\RoleModuleAccess;
use Modules\AccessControl\Support\PagePermissionCatalog;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<RoleModuleAccess>
 */
class RoleModuleAccessFactory extends Factory
{
    protected $model = RoleModuleAccess::class;

    public function definition(): array
    {
        $role = Role::query()->create([
            'name' => 'factory-role-'.fake()->unique()->numerify('#####'),
            'guard_name' => 'web',
        ]);

        return [
            'role_id' => $role->id,
            'module' => PagePermissionCatalog::MODULE_HRM,
            'level' => PageAccessLevel::NONE,
        ];
    }
}
