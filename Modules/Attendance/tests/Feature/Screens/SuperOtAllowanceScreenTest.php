<?php

namespace Modules\Attendance\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Livewire\SuperOtAllowance;
use Modules\Attendance\Models\SuperOtAllowance as SuperOtAllowanceModel;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class SuperOtAllowanceScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('attendance.super-ot-allowance'))->assertRedirect(route('login'));
    }

    public function test_page_needs_timecard_view(): void
    {
        $company = $this->company();
        $user = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($user);

        $this->get(route('attendance.super-ot-allowance'))->assertForbidden();
    }

    public function test_hr_can_save_active_from_and_to_dates(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(SuperOtAllowance::class)
            ->assertSee('Super OT allowance')
            ->set('is_active', true)
            ->set('effective_from', '2026-12-01')
            ->set('effective_to', '2026-12-31')
            ->call('save')
            ->assertSet('notice', 'Super OT allowance saved.')
            ->assertHasNoErrors();

        $row = SuperOtAllowanceModel::query()->where('company_id', $company->id)->firstOrFail();
        $this->assertTrue((bool) $row->is_active);
        $this->assertSame('2026-12-01', $row->effective_from?->toDateString());
        $this->assertSame('2026-12-31', $row->effective_to?->toDateString());
    }

    public function test_user_without_adjust_can_view_but_cannot_save(): void
    {
        $company = $this->company();
        $this->loginAs('auditor', $company);
        CompanyContext::set($company->id);

        $this->get(route('attendance.super-ot-allowance'))->assertOk();

        Livewire::test(SuperOtAllowance::class)
            ->assertSee('Super OT allowance')
            ->assertDontSee('Save')
            ->set('is_active', true)
            ->set('effective_from', '2026-12-01')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, SuperOtAllowanceModel::query()->count());
    }
}
