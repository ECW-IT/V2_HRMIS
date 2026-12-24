<?php

namespace Modules\AccessControl\Livewire\Permissions;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Modules\AccessControl\Support\AccessControlNav;
use Modules\AccessControl\Support\PagePermissionCatalog;

class PermissionPageList extends Component
{
    public string $search = '';

    public function render(): View
    {
        $this->authorize('access-control.view');

        $search = mb_strtolower(trim($this->search));
        $modules = [];

        foreach (PagePermissionCatalog::modules() as $module) {
            $pages = $module['pages'];
            if ($search !== '') {
                $pages = array_values(array_filter(
                    $pages,
                    fn (array $page): bool => str_contains(mb_strtolower($page['label']), $search)
                        || str_contains(mb_strtolower($page['group']), $search)
                        || str_contains(mb_strtolower($module['label']), $search),
                ));
            }

            if ($pages === []) {
                continue;
            }

            $modules[] = [
                'key' => $module['key'],
                'label' => $module['label'],
                'pages' => $pages,
            ];
        }

        return view('accesscontrol::livewire.permissions.permission-page-list', [
            'modules' => $modules,
            'canManage' => Auth::user()?->can('access-control.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Access control',
            'title' => 'Permissions',
            'moduleNav' => AccessControlNav::items('permissions'),
        ]);
    }
}
