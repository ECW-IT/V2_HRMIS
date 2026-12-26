<?php

namespace Modules\AccessControl\Livewire\Roles;

use Illuminate\View\View;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class RolePermissions extends Component
{
    public function mount(int $role): void
    {
        $this->authorize('access-control.view');

        $roleModel = Role::query()->findOrFail($role);
        abort_if($roleModel->main_role_id === null, 404);

        $this->redirect(route('access-control.permissions.sub', [
            'mainRole' => $roleModel->main_role_id,
            'role' => $roleModel->id,
        ]), navigate: false);
    }

    public function render(): View
    {
        return view('accesscontrol::livewire.roles.role-permissions');
    }
}
