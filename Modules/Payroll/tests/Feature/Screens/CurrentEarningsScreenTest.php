<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Payroll\Livewire\CurrentEarningsIndex;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class CurrentEarningsScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_screen_needs_payroll_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest)
            ->get(route('payroll.current-earnings'))
            ->assertForbidden();
    }

    public function test_shows_employee_now_earning_for_open_period(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-15');

        $e = $this->paid();
        $this->loginAs('payroll-officer', $e->company);
        CompanyContext::set($e->company_id);

        Livewire::test(CurrentEarningsIndex::class)
            ->assertSee('Current earnings')
            ->assertSee((string) $e->employee_no)
            ->assertSeeHtml('Now earning')
            ->call('openNowEarning', $e->id)
            ->assertSet('breakdownEmploymentId', $e->id)
            ->assertSee('How now earning is calculated')
            ->assertSee('Attendance details')
            ->assertSee('Pay calculation lines')
            ->assertSee('Worked days')
            ->assertDontSee('EPF (employer 12%)');
    }
}
