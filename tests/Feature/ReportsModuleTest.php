<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class ReportsModuleTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_reports_home_forbidden_without_report_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $user = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($user);

        $this->get(route('reports.index'))->assertForbidden();
    }

    public function test_hr_manager_can_open_reports_module_and_hubs(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Attendance reports')
            ->assertSee('Employee reports')
            ->assertSee('Payroll reports');

        $this->get(route('reports.attendance'))->assertOk();
        $this->get(route('reports.employees'))->assertOk();
        $this->get(route('reports.payroll'))
            ->assertOk()
            ->assertSee('Payroll Summary')
            ->assertSee('Pay slips');
    }

    public function test_payroll_officer_can_open_payroll_reports_hub(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Payroll reports');

        $this->get(route('reports.payroll'))
            ->assertOk()
            ->assertSee('Salary Report (Cash | Bank)');
    }

    public function test_old_report_urls_redirect_into_reports_module(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $this->get(route('attendance.reports'))
            ->assertRedirect(route('reports.attendance'));

        $this->get(route('employees.reports'))
            ->assertRedirect(route('reports.employees'));
    }

    public function test_module_launcher_reports_route_is_registered(): void
    {
        $this->assertTrue(Route::has('reports.index'));
    }
}
