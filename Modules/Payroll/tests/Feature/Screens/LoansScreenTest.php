<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Payroll\Database\Seeders\LoanTypeSeeder;
use Modules\Payroll\Exports\LoansExport;
use Modules\Payroll\Livewire\LoansIndex;
use Modules\Payroll\Models\Loan;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LoansScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_screen_needs_its_permission_and_saves_a_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->seed(LoanTypeSeeder::class);
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);
        $this->get(route('payroll.loans'))->assertForbidden();

        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $employment = $this->hired('2026-01-01', $company);

        Livewire::test(LoansIndex::class)
            ->assertSet('filterStatus', 'OPEN')
            ->call('openCreate')
            ->set('employmentId', (string) $employment->id)
            ->set('loan_type_code', 'STAFF')
            ->set('amount', '10000.00')
            ->set('instalments', '3')
            ->set('first_month', now()->addMonth()->format('Y-m'))
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('Emp no')
            ->assertSee('Pending amount')
            ->assertSee('10000.00');

        $loan = Loan::query()->where('employment_id', $employment->id)->where('amount', '10000.00')->first();
        $this->assertNotNull($loan);

        Livewire::test(LoansIndex::class)
            ->call('openSchedule', $loan->id)
            ->assertSet('showSchedule', true)
            ->assertSee('Loan schedule')
            ->assertSee('Grace month');

        Excel::fake();
        Livewire::test(LoansIndex::class)
            ->call('downloadExcel');
        Excel::assertDownloaded('loans-open.xlsx', fn ($export) => $export instanceof LoansExport);
    }

    public function test_load_cashier_loans_shows_success_notice(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(LoanTypeSeeder::class);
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
                    'id' => 201,
                    'code' => 'CM-LOAN-LOAD',
                    'remarks' => 'Cashier loan',
                    'created_at' => '2026-12-05 10:00:00',
                    'advance_months' => [[
                        'advance_year' => 2026,
                        'advance_month' => 12,
                    ]],
                    'employees' => [[
                        'employee_id' => 99,
                        'employee_no' => (string) $employment->employee_no,
                        'amount' => 8000.0,
                        'remark' => 'Paid at counter',
                    ]],
                ]],
            ], 200),
        ]);

        Livewire::test(LoansIndex::class)
            ->call('openSyncForm')
            ->set('syncMonth', '2026-12')
            ->call('loadCashierLoans')
            ->assertHasNoErrors()
            ->assertSet('formError', null)
            ->assertSet('notice', 'Loaded 1 cashier loan successfully.')
            ->assertSee('Loaded 1 cashier loan successfully.');
    }
}
