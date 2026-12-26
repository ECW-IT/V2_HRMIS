<?php

namespace Modules\AccessControl\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\AccessControl\Livewire\Permissions\MainRolePermissions;
use Modules\AccessControl\Livewire\Permissions\PermissionPageList;
use Modules\AccessControl\Livewire\Permissions\SubRolePermissions;
use Modules\AccessControl\Models\MainRole;
use Modules\AccessControl\Support\MainRoleCatalog;
use Modules\AccessControl\Support\PagePermissionCatalog;
use Modules\Organisation\Models\Company;
use Modules\Payroll\Livewire\LoansIndex;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PagePermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_from_permissions(): void
    {
        $this->get(route('access-control.permissions.index'))->assertRedirect('/login');
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $user = User::factory()->allCompanies()->create(['must_change_password' => false]);

        $this->actingAs($user)
            ->get(route('access-control.permissions.index'))
            ->assertForbidden();
    }

    public function test_permissions_home_lists_main_roles_and_sub_roles(): void
    {
        $user = User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'nav.access-control.permissions',
        )->create(['must_change_password' => false]);

        Livewire::actingAs($user)
            ->test(PermissionPageList::class)
            ->assertSee('Development main role')
            ->assertSee('Customer main role')
            ->assertDontSee('Super admin');

        $development = MainRole::query()->where('code', MainRoleCatalog::DEVELOPMENT)->firstOrFail();
        $customer = MainRole::query()->where('code', MainRoleCatalog::CUSTOMER)->firstOrFail();

        Livewire::actingAs($user)
            ->test(MainRolePermissions::class, ['mainRole' => $development->id])
            ->assertSee('Super admin')
            ->assertSee('CEO')
            ->assertSee('Manager');

        Livewire::actingAs($user)
            ->test(MainRolePermissions::class, ['mainRole' => $customer->id])
            ->assertSee('HR Manager')
            ->assertSee('HR Officer')
            ->assertSee('Payroll officer')
            ->assertSee('Auditor')
            ->assertSee('Line manager');
    }

    public function test_main_role_screen_lists_hrm_attendance_payroll_and_approval_pages(): void
    {
        $user = User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'nav.access-control.permissions',
        )->create(['must_change_password' => false]);

        $development = MainRole::query()->where('code', MainRoleCatalog::DEVELOPMENT)->firstOrFail();

        Livewire::actingAs($user)
            ->test(MainRolePermissions::class, ['mainRole' => $development->id])
            ->assertSee('HRM')
            ->assertSee('Attendance')
            ->assertSee('Payroll')
            ->assertSee('Approval')
            ->assertSee('Active employee list')
            ->assertSee('Resign list')
            ->assertSee('Loans')
            ->assertSee('Daily board')
            ->assertSee('Approvals')
            ->assertDontSee('Add employee')
            ->assertDontSee('Full access')
            ->assertDontSee('Partial access');
    }

    public function test_main_role_page_ticks_limit_sub_role_access(): void
    {
        $user = $this->manager();
        $customer = MainRole::query()->where('code', MainRoleCatalog::CUSTOMER)->firstOrFail();
        $role = Role::findByName('hr-officer');
        $pages = array_values(array_filter(
            array_column(PagePermissionCatalog::viewPages(), 'key'),
            fn (string $key): bool => $key !== 'payroll.loans',
        ));

        Livewire::actingAs($user)
            ->test(MainRolePermissions::class, ['mainRole' => $customer->id])
            ->set('selectedPages', $pages)
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(SubRolePermissions::class, ['mainRole' => $customer->id, 'role' => $role->id])
            ->set('moduleLevels.payroll', 'FULL')
            ->call('save')
            ->assertHasNoErrors();

        $role->refresh();
        $this->assertFalse($role->hasPermissionTo('nav.payroll.loans'));
        $this->assertFalse($role->hasPermissionTo('loan.manage'));
    }

    public function test_full_permission_grants_view_and_manage_on_ticked_pages(): void
    {
        $user = $this->manager();
        $customer = MainRole::query()->where('code', MainRoleCatalog::CUSTOMER)->firstOrFail();
        $role = Role::create(['name' => 'loan-full', 'guard_name' => 'web']);
        $role->forceFill(['main_role_id' => $customer->id])->save();

        Livewire::actingAs($user)
            ->test(MainRolePermissions::class, ['mainRole' => $customer->id])
            ->set('selectedPages', ['payroll.loans'])
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(SubRolePermissions::class, ['mainRole' => $customer->id, 'role' => $role->id])
            ->assertSee('Full access')
            ->assertSee('Partial access')
            ->assertDontSee('Active employee list')
            ->call('toggleLevel', 'payroll', 'FULL')
            ->call('save')
            ->assertHasNoErrors();

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('nav.payroll.loans'));
        $this->assertTrue($role->hasPermissionTo('payroll.view'));
        $this->assertTrue($role->hasPermissionTo('loan.manage'));
        $this->assertFalse($role->hasPermissionTo('nav.employees.list'));
    }

    public function test_partial_permission_is_view_only(): void
    {
        $user = $this->manager();
        $customer = MainRole::query()->where('code', MainRoleCatalog::CUSTOMER)->firstOrFail();
        $role = Role::create(['name' => 'loan-partial', 'guard_name' => 'web']);
        $role->forceFill(['main_role_id' => $customer->id])->save();
        $role->givePermissionTo(['nav.payroll.loans', 'payroll.view', 'loan.manage']);

        Livewire::actingAs($user)
            ->test(MainRolePermissions::class, ['mainRole' => $customer->id])
            ->set('selectedPages', ['payroll.loans'])
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(SubRolePermissions::class, ['mainRole' => $customer->id, 'role' => $role->id])
            ->call('toggleLevel', 'payroll', 'PARTIAL')
            ->call('save')
            ->assertHasNoErrors();

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('nav.payroll.loans'));
        $this->assertTrue($role->hasPermissionTo('payroll.view'));
        $this->assertFalse($role->hasPermissionTo('loan.manage'));
    }

    public function test_super_admin_can_be_set_like_other_development_sub_roles(): void
    {
        $user = $this->manager();
        $development = MainRole::query()->where('code', MainRoleCatalog::DEVELOPMENT)->firstOrFail();
        $superAdmin = Role::findByName('super-admin');

        Livewire::actingAs($user)
            ->test(SubRolePermissions::class, ['mainRole' => $development->id, 'role' => $superAdmin->id])
            ->assertSee('Super admin')
            ->call('toggleLevel', 'payroll', 'PARTIAL')
            ->call('save')
            ->assertHasNoErrors();

        $superAdmin->refresh();
        $this->assertTrue($superAdmin->hasPermissionTo('nav.payroll.loans'));
        $this->assertTrue($superAdmin->hasPermissionTo('payroll.view'));
        $this->assertFalse($superAdmin->hasPermissionTo('loan.manage'));
    }

    public function test_save_is_blocked_if_permission_management_would_be_locked_out(): void
    {
        $admin = User::factory()->allCompanies()->withRole('super-admin')->create([
            'must_change_password' => false,
        ]);
        $development = MainRole::query()->where('code', MainRoleCatalog::DEVELOPMENT)->firstOrFail();
        $superAdmin = Role::findByName('super-admin');

        Livewire::actingAs($admin)
            ->test(SubRolePermissions::class, ['mainRole' => $development->id, 'role' => $superAdmin->id])
            ->call('toggleLevel', 'hrm', 'PARTIAL')
            ->call('save')
            ->assertHasErrors('save');

        $this->assertTrue($superAdmin->fresh()->hasPermissionTo('access-control.manage'));
    }

    public function test_user_without_manage_cannot_save_page_permissions(): void
    {
        $user = User::factory()->allCompanies()->withPermissions('access-control.view')->create([
            'must_change_password' => false,
        ]);
        $customer = MainRole::query()->where('code', MainRoleCatalog::CUSTOMER)->firstOrFail();
        $role = Role::findByName('hr-officer');

        Livewire::actingAs($user)
            ->test(SubRolePermissions::class, ['mainRole' => $customer->id, 'role' => $role->id])
            ->call('save')
            ->assertForbidden();
    }

    public function test_partial_loans_permission_can_open_the_page_but_not_create(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->forCompanies([$company])->withPermissions(
            'payroll.view',
            'nav.payroll.loans',
        )->create(['must_change_password' => false]);

        $this->actingAs($user)
            ->get(route('payroll.loans'))
            ->assertOk();

        Livewire::actingAs($user)
            ->test(LoansIndex::class)
            ->call('openCreate')
            ->assertForbidden();
    }

    private function manager(): User
    {
        return User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'access-control.manage',
        )->create(['must_change_password' => false]);
    }
}
