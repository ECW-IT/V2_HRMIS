<?php

namespace Modules\AccessControl\Livewire\Permissions;

use App\Exceptions\Domain\DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Modules\AccessControl\Services\PagePermissionService;
use Modules\AccessControl\Support\AccessControlNav;
use Modules\AccessControl\Support\PagePermissionCatalog;

class PageRolePermissions extends Component
{
    public string $pageKey = '';

    public string $pageLabel = '';

    public string $moduleLabel = '';

    /** @var array<int, string> */
    public array $levels = [];

    public function mount(string $page, PagePermissionService $permissions): void
    {
        $this->authorize('access-control.view');

        $definition = PagePermissionCatalog::find($page);
        abort_if($definition === null, 404);

        $this->pageKey = $definition['key'];
        $this->pageLabel = $definition['label'];
        $this->moduleLabel = match ($definition['module']) {
            PagePermissionCatalog::MODULE_PAYROLL => 'Payroll',
            PagePermissionCatalog::MODULE_ATTENDANCE => 'Attendance',
            default => 'HRM',
        };

        foreach ($permissions->assignableRoles() as $role) {
            $this->levels[$role->id] = $permissions->levelFor($role, $this->pageKey)->value;
        }
    }

    public function save(PagePermissionService $permissions): void
    {
        $this->authorize('access-control.manage');

        try {
            $permissions->save($this->pageKey, $this->levels);
        } catch (DomainException $exception) {
            $this->addError('levels', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Permissions saved for '.$this->pageLabel.'.');
        $this->redirect(route('access-control.permissions.index'), navigate: false);
    }

    public function render(PagePermissionService $permissions): View
    {
        $this->authorize('access-control.view');

        return view('accesscontrol::livewire.permissions.page-role-permissions', [
            'roles' => $permissions->assignableRoles(),
            'canManage' => Auth::user()?->can('access-control.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Access control',
            'title' => 'Permissions',
            'moduleNav' => AccessControlNav::items('permissions'),
        ]);
    }
}
