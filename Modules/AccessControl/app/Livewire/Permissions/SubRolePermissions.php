<?php

namespace Modules\AccessControl\Livewire\Permissions;

use App\Exceptions\Domain\DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Modules\AccessControl\Enums\PageAccessLevel;
use Modules\AccessControl\Models\MainRole;
use Modules\AccessControl\Services\MainRolePermissionService;
use Modules\AccessControl\Support\AccessControlNav;
use Modules\AccessControl\Support\PagePermissionCatalog;
use Spatie\Permission\Models\Role;

class SubRolePermissions extends Component
{
    public int $mainRoleId;

    public int $subRoleId;

    public string $mainRoleName = '';

    public string $subRoleLabel = '';

    /** @var array<string, string> */
    public array $moduleLevels = [];

    public function mount(int $mainRole, int $role, MainRolePermissionService $permissions): void
    {
        $this->authorize('access-control.view');

        $mainRoleModel = MainRole::query()->findOrFail($mainRole);
        $roleModel = Role::query()->findOrFail($role);
        abort_if((int) $roleModel->main_role_id !== (int) $mainRoleModel->id, 404);

        $this->mainRoleId = $mainRoleModel->id;
        $this->subRoleId = $roleModel->id;
        $this->mainRoleName = $mainRoleModel->name;
        $this->subRoleLabel = $permissions->roleLabel($roleModel);

        foreach (PagePermissionCatalog::modules() as $module) {
            $this->moduleLevels[$module['key']] = $permissions->moduleLevel($roleModel, $module['key'])->value;
        }
    }

    public function toggleLevel(string $module, string $level): void
    {
        $this->authorize('access-control.manage');

        $current = $this->moduleLevels[$module] ?? PageAccessLevel::NONE->value;
        $this->moduleLevels[$module] = $current === $level ? PageAccessLevel::NONE->value : $level;
    }

    public function save(MainRolePermissionService $permissions): void
    {
        $this->authorize('access-control.manage');

        try {
            $permissions->saveSubRole($this->mainRoleId, $this->subRoleId, $this->moduleLevels);
        } catch (DomainException $exception) {
            $this->addError('save', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Permissions saved for '.$this->subRoleLabel.'.');
        $this->redirect(route('access-control.roles.index'), navigate: false);
    }

    public function render(): View
    {
        $this->authorize('access-control.view');

        return view('accesscontrol::livewire.permissions.sub-role-permissions', [
            'modules' => PagePermissionCatalog::modules(),
            'canManage' => Auth::user()?->can('access-control.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Access control',
            'title' => 'Permissions',
            'moduleNav' => AccessControlNav::items('permissions'),
        ]);
    }
}
