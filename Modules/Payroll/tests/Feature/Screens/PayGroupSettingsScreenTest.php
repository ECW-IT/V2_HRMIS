<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Payroll\Database\Seeders\PayGroupSeeder;
use Modules\Payroll\Livewire\PayGroupSettingsIndex;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Models\PayGroupSetting;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class PayGroupSettingsScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_screen_needs_its_permission_and_saves_an_effective_dated_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayGroupSeeder::class);
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);
        $this->get(route('payroll.pay-group-settings'))->assertForbidden();

        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $this->get(route('payroll.pay-group-settings'))
            ->assertOk()
            ->assertSee(route('payroll.pay-group-settings'), false)
            ->assertSee('Pay group settings');
        $group = PayGroup::query()->where('code', 'SHOP_OFFICE')->firstOrFail();
        $from = now()->addMonth()->startOfMonth()->toDateString();

        Livewire::test(PayGroupSettingsIndex::class)
            ->call('openCreate')
            ->set('pay_group_id', (string) $group->id)
            ->set('min_full_days', '24.00')
            ->set('absence_divisor', '30')
            ->set('extra_day_divisor', '30')
            ->set('extra_day_multiplier', '1.50')
            ->set('holiday_work_divisor', '30')
            ->set('ot_hours_divisor', '240')
            ->set('ot_multiplier', '1.50')
            ->set('late_hours_per_month', '240')
            ->set('late_cap_minutes', '120')
            ->set('late_grace_minutes', '0')
            ->set('ot_grace_minutes', '30')
            ->set('half_day_late_minutes', '120')
            ->set('effective_from', $from)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('24.00');

        $this->assertTrue(
            PayGroupSetting::query()
                ->where('pay_group_id', $group->id)
                ->whereDate('effective_from', $from)
                ->where('min_full_days', '24.00')
                ->exists()
        );
        $this->assertTrue(
            PayGroupSetting::query()
                ->where('pay_group_id', $group->id)
                ->whereDate('effective_from', '2026-01-01')
                ->whereNotNull('effective_to')
                ->exists()
        );
    }

    public function test_create_and_rename_a_pay_group(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(PayGroupSettingsIndex::class)
            ->call('openCreateGroup')
            ->set('group_code', 'CASUAL')
            ->set('group_name', 'Casual')
            ->call('saveGroup')
            ->assertHasNoErrors()
            ->assertSet('showGroupForm', false)
            ->assertSee('Casual');

        $group = PayGroup::query()->where('code', 'CASUAL')->firstOrFail();
        $this->assertTrue($group->is_active);

        Livewire::test(PayGroupSettingsIndex::class)
            ->call('openEditGroup', $group->id)
            ->set('group_name', 'Casual staff')
            ->call('saveGroup')
            ->assertHasNoErrors();

        $group->refresh();
        $this->assertSame('CASUAL', $group->code);
        $this->assertSame('Casual staff', $group->name);
    }

    public function test_deactivate_is_refused_while_a_category_uses_the_group(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayGroupSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $group = PayGroup::query()->where('code', 'WAGES_BOARD')->firstOrFail();
        EmployeeCategory::factory()->create(['pay_group_id' => $group->id]);

        Livewire::test(PayGroupSettingsIndex::class)
            ->call('deactivateGroup', $group->id)
            ->assertSee('Cannot deactivate. This pay group is still assigned.');

        $this->assertTrue($group->fresh()->is_active);
    }

    public function test_edit_and_end_the_open_settings_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayGroupSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $group = PayGroup::query()->where('code', 'SHOP_OFFICE')->firstOrFail();
        $setting = PayGroupSetting::query()
            ->where('pay_group_id', $group->id)
            ->whereNull('effective_to')
            ->firstOrFail();

        Livewire::test(PayGroupSettingsIndex::class)
            ->call('openEditSetting', $setting->id)
            ->assertSet('showForm', true)
            ->set('min_full_days', '26.00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $setting->refresh();
        $this->assertSame('26.00', $setting->min_full_days);
        $this->assertSame('2026-01-01', $setting->effective_from->toDateString());
        $this->assertNull($setting->effective_to);

        Livewire::test(PayGroupSettingsIndex::class)
            ->call('openEndSetting', $setting->id)
            ->set('end_on', '2026-06-30')
            ->call('endSetting')
            ->assertHasNoErrors()
            ->assertSet('showEndForm', false);

        $this->assertSame('2026-06-30', $setting->fresh()->effective_to->toDateString());
    }

    public function test_a_closed_settings_row_cannot_be_edited(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayGroupSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $group = PayGroup::query()->where('code', 'EXECUTIVE')->firstOrFail();
        $setting = PayGroupSetting::query()
            ->where('pay_group_id', $group->id)
            ->whereNull('effective_to')
            ->firstOrFail();
        $setting->update(['effective_to' => '2026-06-30']);

        Livewire::test(PayGroupSettingsIndex::class)
            ->call('openEditSetting', $setting->id)
            ->assertSet('showForm', false)
            ->assertSee('A closed pay group setting cannot be edited.');
    }
}
