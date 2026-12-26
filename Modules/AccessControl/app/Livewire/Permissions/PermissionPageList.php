<?php

namespace Modules\AccessControl\Livewire\Permissions;

use Illuminate\View\View;
use Livewire\Component;
use Modules\AccessControl\Services\MainRolePermissionService;
use Modules\AccessControl\Support\AccessControlNav;

class PermissionPageList extends Component
{
    public function render(MainRolePermissionService $permissions): View
    {
        $this->authorize('access-control.view');

        $mainRoles = $permissions->mainRoles()->map(fn ($mainRole) => [
            'id' => $mainRole->id,
            'name' => $mainRole->name,
            'role_count' => $mainRole->roles->count(),
        ]);

        return view('accesscontrol::livewire.permissions.permission-page-list', [
            'mainRoles' => $mainRoles,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Access control',
            'title' => 'Permissions',
            'moduleNav' => AccessControlNav::items('permissions'),
        ]);
    }
}
