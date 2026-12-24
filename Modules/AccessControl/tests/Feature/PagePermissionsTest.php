<?php

namespace Modules\AccessControl\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\AccessControl\Livewire\Permissions\PageRolePermissions;
use Modules\AccessControl\Livewire\Permissions\PermissionPageList;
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

    public function test_permissions_page_lists_hrm_payroll_and_attendance_pages(): void
    {
        $user = User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'nav.access-control.permissions',
        )->create(['must_change_password' => false]);

        Livewire::actingAs($user)
            ->test(PermissionPageList::class)
            ->assertSee('HRM')
            ->assertSee('Payroll')
            ->assertSee('Attendance')
            ->assertSee('Employees')
            ->assertSee('Loans')
            ->assertSee('Daily board');
    }

    public function test_page_permissions_lists_roles_except_super_admin(): void
    {
        $user = User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'nav.access-control.permissions',
        )->create(['must_change_password' => false]);

        Role::findOrCreate('custom-role');

        Livewire::actingAs($user)
            ->test(PageRolePermissions::class, ['page' => 'payroll.loans'])
            ->assertSee('hr-manager')
            ->assertSee('payroll-officer')
            ->assertSee('custom-role')
            ->assertDontSee('super-admin');
    }

    public function test_full_permission_grants_view_and_manage_on_a_page(): void
    {
        $user = User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'access-control.manage',
        )->create(['must_change_password' => false]);

        $role = Role::create(['name' => 'loan-full', 'guard_name' => 'web']);

        Livewire::actingAs($user)
            ->test(PageRolePermissions::class, ['page' => 'payroll.loans'])
            ->set('levels.'.$role->id, 'FULL')
            ->call('save')
            ->assertHasNoErrors();

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('nav.payroll.loans'));
        $this->assertTrue($role->hasPermissionTo('payroll.view'));
        $this->assertTrue($role->hasPermissionTo('loan.manage'));
    }

    public function test_partial_permission_is_view_only(): void
    {
        $user = User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'access-control.manage',
        )->create(['must_change_password' => false]);

        $role = Role::create(['name' => 'loan-partial', 'guard_name' => 'web']);
        $role->givePermissionTo(['nav.payroll.loans', 'payroll.view', 'loan.manage']);

        Livewire::actingAs($user)
            ->test(PageRolePermissions::class, ['page' => 'payroll.loans'])
            ->set('levels.'.$role->id, 'PARTIAL')
            ->call('save')
            ->assertHasNoErrors();

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('nav.payroll.loans'));
        $this->assertTrue($role->hasPermissionTo('payroll.view'));
        $this->assertFalse($role->hasPermissionTo('loan.manage'));
    }

    public function test_none_removes_page_permissions_without_clearing_other_pages(): void
    {
        $user = User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'access-control.manage',
        )->create(['must_change_password' => false]);

        $role = Role::create(['name' => 'loan-none', 'guard_name' => 'web']);
        $role->givePermissionTo([
            'nav.payroll.loans',
            'payroll.view',
            'loan.manage',
            'nav.employees.list',
            'employee.view',
        ]);

        Livewire::actingAs($user)
            ->test(PageRolePermissions::class, ['page' => 'payroll.loans'])
            ->set('levels.'.$role->id, 'NONE')
            ->call('save')
            ->assertHasNoErrors();

        $role->refresh();
        $this->assertFalse($role->hasPermissionTo('nav.payroll.loans'));
        $this->assertFalse($role->hasPermissionTo('loan.manage'));
        $this->assertTrue($role->hasPermissionTo('nav.employees.list'));
        $this->assertTrue($role->hasPermissionTo('employee.view'));
    }

    public function test_cannot_change_super_admin_permissions(): void
    {
        $user = User::factory()->allCompanies()->withPermissions(
            'access-control.view',
            'access-control.manage',
        )->create(['must_change_password' => false]);

        $superAdmin = Role::findByName('super-admin');

        Livewire::actingAs($user)
            ->test(PageRolePermissions::class, ['page' => 'payroll.loans'])
            ->set('levels.'.$superAdmin->id, 'NONE')
            ->call('save')
            ->assertHasErrors('levels');

        $this->assertTrue($superAdmin->fresh()->hasPermissionTo('loan.manage'));
    }

    public function test_user_without_manage_cannot_save_page_permissions(): void
    {
        $user = User::factory()->allCompanies()->withPermissions('access-control.view')->create([
            'must_change_password' => false,
        ]);

        $role = Role::findByName('hr-officer');

        Livewire::actingAs($user)
            ->test(PageRolePermissions::class, ['page' => 'employees.list'])
            ->set('levels.'.$role->id, 'FULL')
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
}
