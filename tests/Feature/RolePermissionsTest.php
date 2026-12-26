<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\AccessControl\Livewire\Permissions\MainRolePermissions;
use Modules\AccessControl\Livewire\Permissions\SubRolePermissions;
use Modules\AccessControl\Livewire\Roles\RoleList;
use Modules\AccessControl\Models\MainRole;
use Modules\AccessControl\Support\MainRoleCatalog;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_from_roles(): void
    {
        $this->get(route('access-control.roles.index'))->assertRedirect('/login');
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $user = User::factory()->allCompanies()->create(['must_change_password' => false]);

        $this->actingAs($user)
            ->get(route('access-control.roles.index'))
            ->assertForbidden();
    }

    public function test_can_create_a_role(): void
    {
        $user = User::factory()->allCompanies()->withPermissions('access-control.view', 'access-control.manage')->create([
            'must_change_password' => false,
        ]);

        $customer = MainRole::query()->where('code', MainRoleCatalog::CUSTOMER)->firstOrFail();

        Livewire::actingAs($user)
            ->test(RoleList::class)
            ->call('openCreate')
            ->set('formName', 'custom-role')
            ->set('formMainRoleId', (string) $customer->id)
            ->call('save')
            ->assertHasNoErrors();

        $role = Role::findByName('custom-role');
        $this->assertNotNull($role);
        $this->assertSame($customer->id, (int) $role->main_role_id);
    }

    public function test_can_sync_permissions_on_a_role(): void
    {
        $user = User::factory()->allCompanies()->withPermissions('access-control.view', 'access-control.manage')->create([
            'must_change_password' => false,
        ]);

        $customer = MainRole::query()->where('code', MainRoleCatalog::CUSTOMER)->firstOrFail();
        $role = Role::create(['name' => 'custom-role', 'guard_name' => 'web']);
        $role->forceFill(['main_role_id' => $customer->id])->save();

        Livewire::actingAs($user)
            ->test(MainRolePermissions::class, ['mainRole' => $customer->id])
            ->set('selectedPages', ['employees.list'])
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(SubRolePermissions::class, ['mainRole' => $customer->id, 'role' => $role->id])
            ->call('toggleLevel', 'hrm', 'PARTIAL')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('access-control.roles.index'));

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('employee.view'));
        $this->assertFalse($role->hasPermissionTo('access-control.view'));
    }

    public function test_cannot_delete_role_that_still_has_users(): void
    {
        $user = User::factory()->allCompanies()->withPermissions('access-control.view', 'access-control.manage')->create([
            'must_change_password' => false,
        ]);

        $role = Role::create(['name' => 'busy-role', 'guard_name' => 'web']);
        $user->assignRole($role);

        Livewire::actingAs($user)
            ->test(RoleList::class)
            ->call('delete', $role->id)
            ->assertHasErrors('delete');

        $this->assertNotNull(Role::findByName('busy-role'));
    }
}
