<?php

namespace Modules\AccessControl\Livewire\Permissions;

use App\Exceptions\Domain\DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Modules\AccessControl\Models\MainRole;
use Modules\AccessControl\Services\MainRolePermissionService;
use Modules\AccessControl\Support\AccessControlNav;
use Modules\AccessControl\Support\PagePermissionCatalog;
use Spatie\Permission\Models\Role;

class MainRolePermissions extends Component
{
    public int $mainRoleId;

    public string $mainRoleName = '';

    /** @var list<string> */
    public array $selectedPages = [];

    public string $openModule = PagePermissionCatalog::MODULE_HRM;

    public function mount(int $mainRole, MainRolePermissionService $permissions): void
    {
        $this->authorize('access-control.view');

        $mainRoleModel = MainRole::query()->findOrFail($mainRole);
        $this->mainRoleId = $mainRoleModel->id;
        $this->mainRoleName = $mainRoleModel->name;
        $this->selectedPages = $permissions->pageKeysFor($mainRoleModel);
    }

    public function toggleModule(string $module): void
    {
        $this->openModule = $this->openModule === $module ? '' : $module;
    }

    public function save(MainRolePermissionService $permissions): void
    {
        $this->authorize('access-control.manage');

        try {
            $permissions->savePages($this->mainRoleId, $this->selectedPages);
        } catch (DomainException $exception) {
            $this->addError('save', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Pages saved for '.$this->mainRoleName.'.');
        $this->redirect(route('access-control.permissions.main', $this->mainRoleId), navigate: false);
    }

    public function render(MainRolePermissionService $permissions): View
    {
        $this->authorize('access-control.view');

        $mainRole = MainRole::query()->with('roles')->findOrFail($this->mainRoleId);
        $subRoles = $mainRole->roles->sortBy('name')->values()->map(fn (Role $role) => [
            'id' => $role->id,
            'label' => $permissions->roleLabel($role),
        ]);

        return view('accesscontrol::livewire.permissions.main-role-permissions', [
            'modules' => PagePermissionCatalog::viewModules(),
            'subRoles' => $subRoles,
            'canManage' => Auth::user()?->can('access-control.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Access control',
            'title' => 'Permissions',
            'moduleNav' => AccessControlNav::items('permissions'),
        ]);
    }
}
