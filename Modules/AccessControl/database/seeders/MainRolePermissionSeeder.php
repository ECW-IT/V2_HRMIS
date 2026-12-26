<?php

namespace Modules\AccessControl\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Modules\AccessControl\Enums\PageAccessLevel;
use Modules\AccessControl\Models\MainRole;
use Modules\AccessControl\Models\MainRolePage;
use Modules\AccessControl\Models\RoleModuleAccess;
use Modules\AccessControl\Services\PagePermissionService;
use Modules\AccessControl\Support\MainRoleCatalog;
use Modules\AccessControl\Support\PagePermissionCatalog;
use Spatie\Permission\Models\Role;

class MainRolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('main_roles') || ! Schema::hasTable('roles')) {
            return;
        }

        Role::findOrCreate('ceo');
        Role::findOrCreate('manager');

        $pagePermissions = app(PagePermissionService::class);

        foreach (MainRoleCatalog::definitions() as $code => $definition) {
            $mainRole = MainRole::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $definition['name']],
            );

            $subRoles = [];
            foreach ($definition['roles'] as $roleName) {
                $role = Role::findOrCreate($roleName);
                $role->forceFill(['main_role_id' => $mainRole->id])->save();
                $subRoles[] = $role->fresh(['permissions']);
            }

            $pageKeys = $code === MainRoleCatalog::DEVELOPMENT
                ? array_column(PagePermissionCatalog::pages(), 'key')
                : $this->pagesOpenedBy($subRoles, $pagePermissions);

            foreach ($pageKeys as $pageKey) {
                MainRolePage::query()->firstOrCreate([
                    'main_role_id' => $mainRole->id,
                    'page_key' => $pageKey,
                ]);
            }

            foreach ($subRoles as $role) {
                foreach (PagePermissionCatalog::modules() as $module) {
                    RoleModuleAccess::query()->firstOrCreate(
                        [
                            'role_id' => $role->id,
                            'module' => $module['key'],
                        ],
                        [
                            'level' => $this->moduleLevel($role, $module['pages'], $pagePermissions),
                        ],
                    );
                }
            }
        }

        $unassigned = Role::query()->whereNull('main_role_id')->get();
        $customer = MainRole::query()->where('code', MainRoleCatalog::CUSTOMER)->first();
        if ($customer !== null) {
            foreach ($unassigned as $role) {
                $role->forceFill(['main_role_id' => $customer->id])->save();
                foreach (PagePermissionCatalog::modules() as $module) {
                    RoleModuleAccess::query()->firstOrCreate(
                        [
                            'role_id' => $role->id,
                            'module' => $module['key'],
                        ],
                        [
                            'level' => $this->moduleLevel($role->fresh(['permissions']), $module['pages'], $pagePermissions),
                        ],
                    );
                }
            }
        }
    }

    /**
     * @param  list<Role>  $roles
     * @return list<string>
     */
    private function pagesOpenedBy(array $roles, PagePermissionService $pagePermissions): array
    {
        $keys = [];
        foreach ($roles as $role) {
            foreach (PagePermissionCatalog::pages() as $page) {
                if ($pagePermissions->levelFor($role, $page['key']) !== PageAccessLevel::NONE) {
                    $keys[$page['key']] = $page['key'];
                }
            }
        }

        return array_values($keys);
    }

    /**
     * @param  list<array{key: string, partial: list<string>, full: list<string>}>  $pages
     */
    private function moduleLevel(Role $role, array $pages, PagePermissionService $pagePermissions): PageAccessLevel
    {
        $seenPartial = false;

        foreach ($pages as $page) {
            $level = $pagePermissions->levelFor($role, $page['key']);
            if ($level === PageAccessLevel::FULL) {
                return PageAccessLevel::FULL;
            }
            if ($level === PageAccessLevel::PARTIAL) {
                $seenPartial = true;
            }
        }

        return $seenPartial ? PageAccessLevel::PARTIAL : PageAccessLevel::NONE;
    }
}
