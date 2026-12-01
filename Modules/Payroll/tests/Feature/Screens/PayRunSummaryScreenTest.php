<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\OrgUnit;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Enums\PayRunEmployeeStatus;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exports\PayRunSummaryExport;
use Modules\Payroll\Livewire\PayRunSummary;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Models\PayRunLine;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class PayRunSummaryScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_a_user_without_a_pay_run_permission_is_forbidden(): void
    {
        $company = $this->company();
        $run = $this->calculatedRun($company);

        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);

        $this->get(route('payroll.pay-runs.summary', $run))->assertForbidden();
    }

    public function test_a_payroll_officer_sees_the_summary_table_with_component_columns(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $unit = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'name' => 'Cutting',
        ]);
        $run = $this->calculatedRun($company);
        $employment = Employment::factory()->create(['company_id' => $company->id]);

        $employee = PayRunEmployee::factory()->create([
            'pay_run_id' => $run->id,
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'status' => PayRunEmployeeStatus::OK,
            'employee_no' => 'ECW 100',
            'name' => 'A. Sample',
            'org_unit_id' => $unit->id,
            'epf_no' => 'EPF-100',
            'gross_sheet1' => '50000.00',
            'gross_sheet2' => '1000.00',
            'total_deductions' => '4000.00',
            'net_pay' => '47000.00',
        ]);

        $basic = PayComponent::factory()->create([
            'code' => 'BASIC_SUM',
            'name' => 'Basic salary',
            'kind' => ComponentKind::EARNING,
            'display_order' => 10,
        ]);
        $perf = PayComponent::factory()->create([
            'code' => 'PERF_SUM',
            'name' => 'Performance allowance',
            'kind' => ComponentKind::EARNING,
            'display_order' => 20,
        ]);
        $hostel = PayComponent::factory()->create([
            'code' => 'HOSTEL_SUM',
            'name' => 'Hostel',
            'kind' => ComponentKind::DEDUCTION,
            'display_order' => 30,
        ]);

        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $basic->id,
            'code' => $basic->code,
            'kind' => ComponentKind::EARNING,
            'amount' => '45000.00',
            'display_order' => 10,
        ]);
        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $perf->id,
            'code' => $perf->code,
            'kind' => ComponentKind::EARNING,
            'amount' => '5000.00',
            'display_order' => 20,
        ]);
        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $hostel->id,
            'code' => $hostel->code,
            'kind' => ComponentKind::DEDUCTION,
            'amount' => '4000.00',
            'display_order' => 30,
        ]);

        Livewire::test(PayRunSummary::class, ['run' => $run])
            ->assertSee('ECW 100')
            ->assertSee('A. Sample')
            ->assertSee('Cutting')
            ->assertSee('EPF-100')
            ->assertSee('Basic salary')
            ->assertSee('Performance allowance')
            ->assertSee('Hostel')
            ->assertSee('45000.00')
            ->assertSee('5000.00')
            ->assertSee('4000.00')
            ->assertSee('51000.00')
            ->assertSee('47000.00');
    }

    public function test_excel_download_is_forbidden_without_export_permission(): void
    {
        $company = $this->company();
        $user = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $user->givePermissionTo(['payrun.approve', 'payroll.view']);
        $this->actingAs($user);
        CompanyContext::set($company->id);

        $run = $this->calculatedRun($company);

        Livewire::test(PayRunSummary::class, ['run' => $run])
            ->call('downloadExcel')
            ->assertForbidden();
    }

    public function test_a_payroll_officer_can_download_excel_with_component_columns(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $run = $this->calculatedRun($company, 2026, 3);
        $employment = Employment::factory()->create(['company_id' => $company->id]);

        $employee = PayRunEmployee::factory()->create([
            'pay_run_id' => $run->id,
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'status' => PayRunEmployeeStatus::OK,
            'employee_no' => 'ECW 200',
            'name' => 'B. Sample',
            'epf_no' => 'EPF-200',
            'gross_sheet1' => '30000.00',
            'gross_sheet2' => '0.00',
            'total_deductions' => '2000.00',
            'net_pay' => '28000.00',
        ]);

        $basic = PayComponent::factory()->create([
            'code' => 'BASIC_XL',
            'name' => 'Basic salary',
            'kind' => ComponentKind::EARNING,
            'display_order' => 10,
        ]);
        $meals = PayComponent::factory()->create([
            'code' => 'MEALS_XL',
            'name' => 'Meals',
            'kind' => ComponentKind::DEDUCTION,
            'display_order' => 40,
        ]);

        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $basic->id,
            'code' => $basic->code,
            'kind' => ComponentKind::EARNING,
            'amount' => '30000.00',
            'display_order' => 10,
        ]);
        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $meals->id,
            'code' => $meals->code,
            'kind' => ComponentKind::DEDUCTION,
            'amount' => '2000.00',
            'display_order' => 40,
        ]);

        Excel::fake();

        Livewire::test(PayRunSummary::class, ['run' => $run])
            ->call('downloadExcel');

        Excel::assertDownloaded('pay-run-summary-2026-03.xlsx', function (PayRunSummaryExport $export) {
            $heads = $export->headings();
            $rows = $export->array();

            return $heads === ['Emp no.', 'Name', 'Department', 'EPF no.', 'Basic salary', 'Gross salary', 'Meals', 'Deductions', 'Net salary']
                && collect($rows)->contains(
                    fn (array $row): bool => ($row[0] ?? null) === 'ECW 200'
                        && ($row[1] ?? null) === 'B. Sample'
                        && ($row[3] ?? null) === 'EPF-200'
                        && ($row[4] ?? null) === '30000.00'
                        && ($row[5] ?? null) === '30000.00'
                        && ($row[6] ?? null) === '2000.00'
                        && ($row[7] ?? null) === '2000.00'
                        && ($row[8] ?? null) === '28000.00'
                );
        });
    }

    public function test_gross_salary_appears_after_all_earning_columns(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $run = $this->calculatedRun($company, 2026, 4);
        $employment = Employment::factory()->create(['company_id' => $company->id]);
        $employee = PayRunEmployee::factory()->create([
            'pay_run_id' => $run->id,
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'status' => PayRunEmployeeStatus::OK,
            'employee_no' => 'ECW 300',
            'name' => 'C. Sample',
            'gross_sheet1' => '55000.00',
            'gross_sheet2' => '0.00',
            'total_deductions' => '1000.00',
            'net_pay' => '54000.00',
        ]);

        $basic = PayComponent::factory()->create([
            'code' => 'BASIC_ORD',
            'name' => 'Basic salary',
            'kind' => ComponentKind::EARNING,
            'display_order' => 10,
        ]);
        $perf = PayComponent::factory()->create([
            'code' => 'PERF_ORD',
            'name' => 'Performance allowance',
            'kind' => ComponentKind::EARNING,
            'display_order' => 20,
        ]);
        $hostel = PayComponent::factory()->create([
            'code' => 'HOSTEL_ORD',
            'name' => 'Hostel',
            'kind' => ComponentKind::DEDUCTION,
            'display_order' => 30,
        ]);

        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $basic->id,
            'code' => $basic->code,
            'kind' => ComponentKind::EARNING,
            'amount' => '50000.00',
        ]);
        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $perf->id,
            'code' => $perf->code,
            'kind' => ComponentKind::EARNING,
            'amount' => '5000.00',
        ]);
        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $hostel->id,
            'code' => $hostel->code,
            'kind' => ComponentKind::DEDUCTION,
            'amount' => '1000.00',
        ]);

        Excel::fake();

        Livewire::test(PayRunSummary::class, ['run' => $run])
            ->assertSeeInOrder(['Basic salary', 'Performance allowance', 'Gross salary', 'Hostel', 'Deductions', 'Net salary'])
            ->call('downloadExcel');

        Excel::assertDownloaded('pay-run-summary-2026-04.xlsx', function (PayRunSummaryExport $export) {
            return $export->headings() === [
                'Emp no.',
                'Name',
                'Department',
                'EPF no.',
                'Basic salary',
                'Performance allowance',
                'Gross salary',
                'Hostel',
                'Deductions',
                'Net salary',
            ];
        });
    }

    private function calculatedRun(Company $company, int $year = 2026, int $month = 1): PayRun
    {
        return PayRun::factory()->create([
            'company_id' => $company->id,
            'pay_period_id' => PayPeriod::factory()->create([
                'company_id' => $company->id,
                'year' => $year,
                'month' => $month,
            ])->id,
            'status' => PayRunStatus::CALCULATED,
        ]);
    }
}
