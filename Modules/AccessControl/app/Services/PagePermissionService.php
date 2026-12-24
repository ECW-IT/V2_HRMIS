<?php

namespace Modules\AccessControl\Services;

use App\Models\AuditLog;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Enums\PageAccessLevel;
use Modules\AccessControl\Exceptions\InvalidPagePermission;
use Modules\AccessControl\Support\PagePermissionCatalog;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class PagePermissionService
{
    /** @return Collection<int, Role> */
    public function assignableRoles(): Collection
    {
        return Role::query()
            ->with('permissions')
            ->where('name', '!=', 'super-admin')
            ->orderBy('name')
            ->get();
    }

    public function levelFor(Role $role, string $pageKey): PageAccessLevel
    {
        $page = $this->page($pageKey);
        $held = $role->permissions->pluck('name')->all();
        $write = array_values(array_diff($page['full'], $page['partial']));

        if ($write !== [] && $this->holdsAny($held, $write)) {
            return PageAccessLevel::FULL;
        }

        if ($this->holdsAll($held, $page['partial'])) {
            return $write === [] ? PageAccessLevel::FULL : PageAccessLevel::PARTIAL;
        }

        return PageAccessLevel::NONE;
    }

    /**
     * @param  array<int|string, string>  $levels
     */
    public function save(string $pageKey, array $levels): void
    {
        $page = $this->page($pageKey);

        DB::transaction(function () use ($page, $levels): void {
            foreach ($levels as $roleId => $levelValue) {
                $role = Role::query()->with('permissions')->find((int) $roleId);
                if ($role === null) {
                    throw new InvalidPagePermission('That role was not found.');
                }

                if ($role->name === 'super-admin') {
                    throw new InvalidPagePermission('Super admin always has full access and cannot be changed here.');
                }

                $level = PageAccessLevel::tryFrom($levelValue);
                if ($level === null) {
                    throw new InvalidPagePermission('Choose none, partial, or full permission.');
                }

                $current = $this->levelFor($role, $page['key']);
                if ($current === $level) {
                    continue;
                }

                $this->applyLevel($role, $page, $level);
            }
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * @param  array{key: string, partial: list<string>, full: list<string>}  $page
     */
    private function applyLevel(Role $role, array $page, PageAccessLevel $level): void
    {
        $old = $role->permissions->pluck('name')->sort()->values()->all();
        $held = $old;
        $neededElsewhere = $this->permissionsNeededByOtherPages($role, $page['key']);
        $wanted = match ($level) {
            PageAccessLevel::FULL => $page['full'],
            PageAccessLevel::PARTIAL => $page['partial'],
            PageAccessLevel::NONE => [],
        };

        $pagePermissions = array_values(array_unique([...$page['partial'], ...$page['full']]));
        $next = [];
        foreach ($held as $permission) {
            $belongsToPage = in_array($permission, $pagePermissions, true);
            if ($belongsToPage && ! in_array($permission, $wanted, true) && ! in_array($permission, $neededElsewhere, true)) {
                continue;
            }
            $next[] = $permission;
        }

        foreach ($wanted as $permission) {
            Permission::findOrCreate($permission);
            $next[] = $permission;
        }

        $next = array_values(array_unique($next));
        sort($next);
        $role->syncPermissions($next);

        $new = $role->fresh()->permissions->pluck('name')->sort()->values()->all();
        if ($old !== $new) {
            AuditLog::query()->create([
                'user_id' => Auth::id(),
                'company_id' => null,
                'auditable_type' => Role::class,
                'auditable_id' => $role->id,
                'event' => 'UPDATED',
                'old_values' => ['permissions' => $old, 'page' => $page['key']],
                'new_values' => ['permissions' => $new, 'page' => $page['key'], 'level' => $level->value],
                'reason' => AuditLogger::currentReason(),
                'ip' => request()->ip(),
                'created_at' => now(),
            ]);
        }
    }

    /** @return list<string> */
    private function permissionsNeededByOtherPages(Role $role, string $pageKey): array
    {
        $needed = [];
        foreach (PagePermissionCatalog::pages() as $page) {
            if ($page['key'] === $pageKey) {
                continue;
            }

            $level = $this->levelFor($role, $page['key']);
            $permissions = match ($level) {
                PageAccessLevel::FULL => $page['full'],
                PageAccessLevel::PARTIAL => $page['partial'],
                PageAccessLevel::NONE => [],
            };

            foreach ($permissions as $permission) {
                $needed[$permission] = $permission;
            }
        }

        return array_values($needed);
    }

    /**
     * @param  list<string>  $held
     * @param  list<string>  $needed
     */
    private function holdsAll(array $held, array $needed): bool
    {
        foreach ($needed as $permission) {
            if (! in_array($permission, $held, true)) {
                return false;
            }
        }

        return $needed !== [];
    }

    /**
     * @param  list<string>  $held
     * @param  list<string>  $needed
     */
    private function holdsAny(array $held, array $needed): bool
    {
        foreach ($needed as $permission) {
            if (in_array($permission, $held, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{key: string, label: string, module: string, group: string, nav: string, partial: list<string>, full: list<string>}
     */
    private function page(string $pageKey): array
    {
        $page = PagePermissionCatalog::find($pageKey);
        if ($page === null) {
            throw new InvalidPagePermission('That page was not found.');
        }

        return $page;
    }
}
