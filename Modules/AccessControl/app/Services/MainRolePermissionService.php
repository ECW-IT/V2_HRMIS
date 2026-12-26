<?php

namespace Modules\AccessControl\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Enums\PageAccessLevel;
use Modules\AccessControl\Exceptions\InvalidMainRolePermission;
use Modules\AccessControl\Models\MainRole;
use Modules\AccessControl\Models\MainRolePage;
use Modules\AccessControl\Models\RoleModuleAccess;
use Modules\AccessControl\Support\MainRoleCatalog;
use Modules\AccessControl\Support\PagePermissionCatalog;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class MainRolePermissionService
{
    /** @return Collection<int, MainRole> */
    public function mainRoles(): Collection
    {
        return MainRole::query()
            ->with(['roles' => fn ($query) => $query->orderBy('name')])
            ->orderBy('id')
            ->get();
    }

    /** @return list<string> */
    public function pageKeysFor(MainRole $mainRole): array
    {
        $stored = $mainRole->pages()->orderBy('page_key')->pluck('page_key')->all();
        $viewKeys = [];

        foreach (PagePermissionCatalog::viewPages() as $page) {
            if (in_array($page['key'], $stored, true)) {
                $viewKeys[] = $page['key'];
            }
        }

        foreach (PagePermissionCatalog::pages() as $page) {
            if ($page['view'] || $page['parent'] === null) {
                continue;
            }
            if (in_array($page['key'], $stored, true) && ! in_array($page['parent'], $viewKeys, true)) {
                $viewKeys[] = $page['parent'];
            }
        }

        return $viewKeys;
    }

    public function moduleLevel(Role $role, string $module): PageAccessLevel
    {
        $row = RoleModuleAccess::query()
            ->where('role_id', $role->id)
            ->where('module', $module)
            ->first();

        return $row?->level ?? PageAccessLevel::NONE;
    }

    /**
     * @param  list<string>  $pageKeys
     */
    public function savePages(int $mainRoleId, array $pageKeys): void
    {
        $mainRole = MainRole::query()->find($mainRoleId);
        if ($mainRole === null) {
            throw new InvalidMainRolePermission('That main role was not found.');
        }

        $pageKeys = $this->normalizedViewPages($pageKeys);

        DB::transaction(function () use ($mainRole, $pageKeys): void {
            $oldPages = $this->pageKeysFor($mainRole);

            $mainRole->pages()->delete();
            foreach ($this->storedPageKeys($pageKeys) as $pageKey) {
                MainRolePage::query()->create([
                    'main_role_id' => $mainRole->id,
                    'page_key' => $pageKey,
                ]);
            }

            $this->rebuildMainRole($mainRole, $pageKeys);

            $newPages = $pageKeys;
            sort($oldPages);
            sort($newPages);

            if ($oldPages !== $newPages) {
                AuditLog::query()->create([
                    'user_id' => Auth::id(),
                    'company_id' => null,
                    'auditable_type' => MainRole::class,
                    'auditable_id' => $mainRole->id,
                    'event' => 'UPDATED',
                    'old_values' => ['pages' => $oldPages],
                    'new_values' => ['pages' => $newPages],
                    'reason' => AuditLogger::currentReason(),
                    'ip' => request()->ip(),
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * @param  array<string, string>  $moduleLevels
     */
    public function saveSubRole(int $mainRoleId, int $subRoleId, array $moduleLevels): void
    {
        $mainRole = MainRole::query()->find($mainRoleId);
        if ($mainRole === null) {
            throw new InvalidMainRolePermission('That main role was not found.');
        }

        $subRole = Role::query()->find($subRoleId);
        if ($subRole === null || (int) $subRole->main_role_id !== (int) $mainRole->id) {
            throw new InvalidMainRolePermission('That sub-role does not belong to this main role.');
        }

        $levels = [];
        foreach (PagePermissionCatalog::modules() as $module) {
            $value = $moduleLevels[$module['key']] ?? PageAccessLevel::NONE->value;
            $level = PageAccessLevel::tryFrom($value);
            if ($level === null) {
                throw new InvalidMainRolePermission('Choose full access, partial access, or no access.');
            }
            $levels[$module['key']] = $level;
        }

        DB::transaction(function () use ($mainRole, $subRole, $levels): void {
            $oldLevels = $this->levelsForRole($subRole);

            foreach ($levels as $module => $level) {
                RoleModuleAccess::query()->updateOrCreate(
                    [
                        'role_id' => $subRole->id,
                        'module' => $module,
                    ],
                    ['level' => $level],
                );
            }

            $this->rebuildMainRole($mainRole, $this->normalizedViewPages($this->pageKeysFor($mainRole)));

            $newLevels = [];
            foreach ($levels as $module => $level) {
                $newLevels[$module] = $level->value;
            }

            if ($oldLevels !== $newLevels) {
                AuditLog::query()->create([
                    'user_id' => Auth::id(),
                    'company_id' => null,
                    'auditable_type' => MainRole::class,
                    'auditable_id' => $mainRole->id,
                    'event' => 'UPDATED',
                    'old_values' => [
                        'role' => $subRole->name,
                        'levels' => $oldLevels,
                    ],
                    'new_values' => [
                        'role' => $subRole->name,
                        'levels' => $newLevels,
                    ],
                    'reason' => AuditLogger::currentReason(),
                    'ip' => request()->ip(),
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * @param  list<string>  $pageKeys
     */
    private function rebuildMainRole(MainRole $mainRole, array $pageKeys): void
    {
        $proposed = [];
        foreach (Role::query()->with('permissions')->get() as $role) {
            $proposed[$role->id] = $this->permissionsAfterRebuild($role, $mainRole->id, $pageKeys);
        }

        if (! $this->someoneCanManagePermissions($proposed)) {
            throw new InvalidMainRolePermission('At least one user must keep permission to manage access control.');
        }

        foreach (Role::query()->where('main_role_id', $mainRole->id)->with('permissions')->get() as $role) {
            $this->syncRolePermissions($role, $proposed[$role->id]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * @param  list<mixed>  $pageKeys
     * @return list<string>
     */
    private function normalizedViewPages(array $pageKeys): array
    {
        $allowedKeys = array_column(PagePermissionCatalog::viewPages(), 'key');

        return array_values(array_unique(array_values(array_filter(
            $pageKeys,
            fn (mixed $key): bool => is_string($key) && in_array($key, $allowedKeys, true),
        ))));
    }

    /**
     * @param  list<string>  $viewPageKeys
     * @return list<string>
     */
    private function storedPageKeys(array $viewPageKeys): array
    {
        $keys = $viewPageKeys;
        foreach (PagePermissionCatalog::pages() as $page) {
            if (! $page['view'] && $page['parent'] !== null && in_array($page['parent'], $viewPageKeys, true)) {
                $keys[] = $page['key'];
            }
        }

        return array_values(array_unique($keys));
    }

    public function assignToMainRole(Role $role, int $mainRoleId): void
    {
        $mainRole = MainRole::query()->find($mainRoleId);
        if ($mainRole === null) {
            throw new InvalidMainRolePermission('Choose Development or Customer.');
        }

        $role->forceFill(['main_role_id' => $mainRole->id])->save();

        foreach (PagePermissionCatalog::modules() as $module) {
            RoleModuleAccess::query()->firstOrCreate(
                [
                    'role_id' => $role->id,
                    'module' => $module['key'],
                ],
                ['level' => PageAccessLevel::NONE],
            );
        }
    }

    public function roleLabel(Role $role): string
    {
        return MainRoleCatalog::label($role->name);
    }

    /**
     * @return array<string, string>
     */
    private function levelsForRole(Role $role): array
    {
        $levels = [];
        foreach (PagePermissionCatalog::modules() as $module) {
            $levels[$module['key']] = $this->moduleLevel($role, $module['key'])->value;
        }

        return $levels;
    }

    /**
     * @param  list<string>  $pageKeys
     * @return list<string>
     */
    private function permissionsAfterRebuild(Role $role, int $mainRoleId, array $pageKeys): array
    {
        $held = $role->permissions->pluck('name')->all();
        $managed = PagePermissionCatalog::managedPermissions();
        $kept = array_values(array_diff($held, $managed));

        if ((int) $role->main_role_id !== $mainRoleId) {
            return $held;
        }

        $granted = [];
        foreach (PagePermissionCatalog::pages() as $page) {
            $allowed = $page['view']
                ? in_array($page['key'], $pageKeys, true)
                : ($page['parent'] !== null && in_array($page['parent'], $pageKeys, true));

            if (! $allowed) {
                continue;
            }

            $level = $this->moduleLevel($role, $page['module']);
            if (! $page['view'] && $level !== PageAccessLevel::FULL) {
                continue;
            }

            $wanted = match ($level) {
                PageAccessLevel::FULL => $page['full'],
                PageAccessLevel::PARTIAL => $page['partial'],
                PageAccessLevel::NONE => [],
            };

            foreach ($wanted as $permission) {
                $granted[$permission] = $permission;
            }
        }

        $next = array_values(array_unique([...$kept, ...array_values($granted)]));
        sort($next);

        return $next;
    }

    /**
     * @param  array<int, list<string>>  $proposed
     */
    private function someoneCanManagePermissions(array $proposed): bool
    {
        $users = User::query()
            ->where('is_active', true)
            ->with(['roles.permissions', 'permissions'])
            ->get();

        foreach ($users as $user) {
            if ($user->permissions->contains('name', 'access-control.manage')) {
                return true;
            }

            foreach ($user->roles as $role) {
                $held = $proposed[$role->id] ?? $role->permissions->pluck('name')->all();
                if (in_array('access-control.manage', $held, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function syncRolePermissions(Role $role, array $permissions): void
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        $role->syncPermissions($permissions);
    }
}
