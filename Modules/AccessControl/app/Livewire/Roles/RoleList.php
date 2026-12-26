<?php

namespace Modules\AccessControl\Livewire\Roles;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\AccessControl\Models\MainRole;
use Modules\AccessControl\Models\RoleModuleAccess;
use Modules\AccessControl\Services\MainRolePermissionService;
use Modules\AccessControl\Support\AccessControlNav;
use Spatie\Permission\Models\Role;

class RoleList extends Component
{
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $formName = '';

    public string $formMainRoleId = '';

    public function openCreate(): void
    {
        $this->authorize('access-control.manage');
        $this->editingId = null;
        $this->formName = '';
        $this->formMainRoleId = '';
        $this->showForm = true;
    }

    public function openEdit(int $roleId): void
    {
        $this->authorize('access-control.manage');
        $role = Role::query()->findOrFail($roleId);
        $this->editingId = $role->id;
        $this->formName = $role->name;
        $this->formMainRoleId = $role->main_role_id !== null ? (string) $role->main_role_id : '';
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->formName = '';
        $this->formMainRoleId = '';
    }

    public function save(MainRolePermissionService $permissions): void
    {
        $this->authorize('access-control.manage');

        $validated = $this->validate([
            'formName' => [
                'required',
                'string',
                'max:125',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('roles', 'name')->ignore($this->editingId),
            ],
            'formMainRoleId' => [
                'required',
                'integer',
                Rule::exists('main_roles', 'id'),
            ],
        ], [
            'formName.regex' => 'Use a lower-case slug such as hr-officer.',
            'formMainRoleId.required' => 'Choose Development or Customer.',
        ]);

        if ($this->editingId === null) {
            $role = Role::create([
                'name' => $validated['formName'],
                'guard_name' => 'web',
            ]);
        } else {
            $role = Role::query()->findOrFail($this->editingId);
            $role->update(['name' => $validated['formName']]);
        }

        try {
            $permissions->assignToMainRole($role, (int) $validated['formMainRoleId']);
        } catch (DomainException $exception) {
            $this->addError('formMainRoleId', $exception->getMessage());

            return;
        }

        $this->closeForm();
    }

    public function delete(int $roleId): void
    {
        $this->authorize('access-control.manage');

        $role = Role::query()->findOrFail($roleId);
        $userCount = User::role($role->name)->count();

        if ($userCount > 0) {
            $this->addError('delete', 'This role still has users assigned. Reassign them before deleting.');

            return;
        }

        RoleModuleAccess::query()->where('role_id', $role->id)->delete();
        $role->delete();
    }

    public function render(): View
    {
        $this->authorize('access-control.view');

        $roles = Role::query()
            ->with('permissions')
            ->withCount('users')
            ->when($this->search !== '', function ($query) {
                $query->where('name', 'like', '%'.$this->search.'%');
            })
            ->orderBy('name')
            ->get();

        $mainRoles = MainRole::query()->orderBy('id')->get()->keyBy('id');

        return view('accesscontrol::livewire.roles.role-list', [
            'roles' => $roles,
            'mainRoles' => $mainRoles,
            'canManage' => Auth::user()?->can('access-control.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Access control',
            'title' => 'Roles',
            'moduleNav' => AccessControlNav::items('roles'),
        ]);
    }
}
