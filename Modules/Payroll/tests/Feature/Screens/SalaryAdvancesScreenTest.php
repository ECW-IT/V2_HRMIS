<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Calendar\Models\PayPeriod;
use Modules\Calendar\Services\PayPeriodService;
use Modules\Payroll\Database\Seeders\LoanTypeSeeder;
use Modules\Payroll\Enums\AdvanceStatus;
use Modules\Payroll\Enums\LoanStatus;
use Modules\Payroll\Livewire\SalaryAdvancesIndex;
use Modules\Payroll\Models\Loan;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Services\AdvanceService;
use Modules\Workflow\Services\ApprovalService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class SalaryAdvancesScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_screen_needs_its_permission_and_saves_a_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->travelTo('2026-11-15');
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);
        $this->get(route('payroll.advances'))->assertForbidden();

        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $employment = $this->hired('2026-01-01', $company);
        $period = PayPeriod::factory()->create([
            'company_id' => $company->id,
            'year' => 2026,
            'month' => 11,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        Livewire::test(SalaryAdvancesIndex::class)
            ->assertSet('filterPayPeriodId', (string) $period->id)
            ->call('openCreate')
            ->assertSet('showForm', true)
            ->set('advanceType', 'casual')
            ->set('requestDate', '2026-11-10')
            ->set('casualDate', '2026-11-10')
            ->set('formPayPeriodId', (string) $period->id)
            ->set('employmentId', (string) $employment->id)
            ->set('amount', '5000.00')
            ->set('reason', 'Travel')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('5000.00');

        $advance = SalaryAdvance::query()->where('employment_id', $employment->id)->where('amount', '5000.00')->first();
        $this->assertNotNull($advance);
        $this->assertSame('5000.00', (string) $advance->approved_amount);
        $this->assertSame('2026-11-10', $advance->requested_on->toDateString());
    }

    public function test_paid_button_approves_then_marks_pending_advance_paid(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->travelTo('2026-12-15');

        $employment = $this->paid();
        $company = $employment->company;
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $advance = app(AdvanceService::class)->request($employment, $period, '30000.00', null, $officer);

        Livewire::test(SalaryAdvancesIndex::class)
            ->set('filterPayPeriodId', (string) $period->id)
            ->set('selectedAdvanceIds', [$advance->id])
            ->call('openPaidForm')
            ->assertSet('showPaidForm', true)
            ->set('paidOn', '2026-12-15')
            ->call('confirmPaid')
            ->assertSet('showPaidForm', false)
            ->assertSet('formError', null);

        $this->assertSame(AdvanceStatus::PAID, $advance->fresh()->status);
        $this->assertSame('2026-12-15', $advance->fresh()->paid_on?->toDateString());
    }

    public function test_convert_to_loan_turns_a_paid_advance_into_an_active_loan(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->seed(LoanTypeSeeder::class);
        $this->travelTo('2026-12-15');

        $employment = $this->paid();
        $company = $employment->company;
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $advances = app(AdvanceService::class);
        $advance = $advances->request($employment, $period, '30000.00', null, $officer);

        $manager = User::factory()
            ->forCompanies([$company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);
        app(ApprovalService::class)->approve($advance->approvalRequest, $manager);
        $advances->markPaid($advance->fresh(), '2026-12-10', null, $officer);

        Livewire::test(SalaryAdvancesIndex::class)
            ->set('filterPayPeriodId', (string) $period->id)
            ->assertSee('Convert to loan')
            ->call('openConvertForm', $advance->id)
            ->set('convertInstalments', '3')
            ->set('convertFirstMonth', '2027-01-01')
            ->call('convertToLoan')
            ->assertHasNoErrors()
            ->assertSet('formError', null);

        $this->assertSame(AdvanceStatus::CONVERTED, $advance->fresh()->status);

        $loan = Loan::query()->where('employment_id', $employment->id)->first();
        $this->assertNotNull($loan);
        $this->assertSame(LoanStatus::ACTIVE, $loan->status);
        $this->assertSame($loan->id, $advance->fresh()->converted_loan_id);
        $this->assertCount(3, $loan->instalmentRows);
    }

    public function test_load_cashier_advances_shows_success_notice(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-15');

        $employment = $this->paid();
        $company = $employment->company;
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        config([
            'payroll.cashier.base_url' => 'http://erpapi.test/api/v1',
            'payroll.cashier.timeout' => 5,
            'payroll.cashier.integration_system' => 'payroll',
            'payroll.cashier.branch_by_company' => [(int) $company->id => 1],
        ]);

        Http::fake([
            'erpapi.test/api/v1/cashier/cash_movement/employee-advance*' => Http::response([
                'status' => true,
                'data' => [[
                    'id' => 101,
                    'code' => 'CM-LOAD',
                    'remarks' => 'Cashier advance',
                    'created_at' => '2026-12-05 10:00:00',
                    'advance_months' => [[
                        'advance_year' => 2026,
                        'advance_month' => 12,
                    ]],
                    'employees' => [[
                        'employee_id' => 99,
                        'employee_no' => (string) $employment->employee_no,
                        'amount' => 5000.0,
                        'remark' => 'Paid at counter',
                        'installments' => 1,
                    ]],
                ]],
            ], 200),
        ]);

        Livewire::test(SalaryAdvancesIndex::class)
            ->call('openSyncForm')
            ->set('syncMonth', '2026-12')
            ->call('loadCashierAdvances')
            ->assertHasNoErrors()
            ->assertSet('formError', null)
            ->assertSet('notice', 'Loaded 1 cashier advance successfully.')
            ->assertSee('Loaded 1 cashier advance successfully.');
    }
}
