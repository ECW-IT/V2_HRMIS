<?php

namespace Modules\Payroll\Tests\Feature;

use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Payroll\Database\Seeders\LoanTypeSeeder;
use Modules\Payroll\Enums\AdvanceStatus;
use Modules\Payroll\Models\Loan;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Services\AdvanceCashierSyncService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class AdvanceCashierSyncServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private function configureBranch(int $companyId, int $branchId = 10): void
    {
        config([
            'payroll.cashier.base_url' => 'http://erpapi.test/api/v1',
            'payroll.cashier.timeout' => 5,
            'payroll.cashier.integration_system' => 'payroll',
            'payroll.cashier.branch_by_company' => [$companyId => $branchId],
        ]);
    }

    /** @return array<string, mixed> */
    private function apiPayload(string $empNo, string $code = 'CM-1', float $amount = 5000.0, int $installments = 1): array
    {
        return [
            'status' => true,
            'data' => [[
                'id' => 101,
                'code' => $code,
                'remarks' => 'Cashier advance',
                'created_at' => '2026-12-05 10:00:00',
                'advance_months' => [[
                    'advance_year' => 2026,
                    'advance_month' => 12,
                ]],
                'employees' => [[
                    'employee_id' => 99,
                    'employee_no' => $empNo,
                    'amount' => $amount,
                    'remark' => 'Paid at counter',
                    'installments' => $installments,
                ]],
            ]],
        ];
    }

    public function test_fetch_matches_employee(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-15');

        $employment = $this->paid();
        $company = $employment->company;
        $this->configureBranch((int) $company->id);
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        Http::fake([
            'erpapi.test/api/v1/cashier/cash_movement/employee-advance*' => Http::response($this->apiPayload(
                (string) $employment->employee_no,
                'CM-NEW',
            ), 200),
        ]);

        $rows = app(AdvanceCashierSyncService::class)->fetch('2026-12', (int) $company->id);

        $this->assertCount(1, $rows);
        $this->assertSame('new', $rows[0]['status']);
        $this->assertSame((int) $employment->id, $rows[0]['employment_id']);
    }

    public function test_fetch_marks_unknown_employee_unmatched(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-15');

        $company = $this->company();
        $this->configureBranch((int) $company->id);
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        Http::fake([
            'erpapi.test/api/v1/cashier/cash_movement/employee-advance*' => Http::response(
                $this->apiPayload('UNKNOWN-99', 'CM-UNMATCH'),
                200,
            ),
        ]);

        $rows = app(AdvanceCashierSyncService::class)->fetch('2026-12', (int) $company->id);

        $this->assertCount(1, $rows);
        $this->assertSame('unmatched', $rows[0]['status']);
        $this->assertNull($rows[0]['employment_id']);
    }

    public function test_sync_creates_paid_advance_for_instalments_one(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-15');

        $employment = $this->paid();
        $company = $employment->company;
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $this->configureBranch((int) $company->id);

        Http::fake([
            'erpapi.test/api/v1/cashier/cash_movement/employee-advance*' => Http::response($this->apiPayload(
                (string) $employment->employee_no,
                'CM-PAY-1',
            ), 200),
            'erpapi.test/api/v1/cashier/cash_movement/update-sync-status' => Http::response(['status' => true], 200),
        ]);

        $sync = app(AdvanceCashierSyncService::class);
        $rows = $sync->fetch('2026-12', (int) $company->id);
        $result = $sync->syncOne($rows[0], (int) $company->id, $officer);

        $this->assertTrue($result['success']);
        $this->assertFalse($result['already_synced']);

        $advance = SalaryAdvance::query()->findOrFail($result['advance_id']);
        $this->assertSame(AdvanceStatus::PAID, $advance->status);
        $this->assertSame('5000.00', (string) $advance->amount);
        $this->assertSame('CM-PAY-1', $advance->cashier_code);
        $this->assertSame(101, (int) $advance->cashier_cash_movement_id);
        $this->assertSame('2026-12-05', $advance->paid_on->toDateString());
        $this->assertNull($advance->converted_loan_id);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'update-sync-status')
                && (int) $request['cash_movement_id'] === 101
                && (int) $request['sync_reference_id'] > 0;
        });
    }

    public function test_duplicate_cashier_code_is_skipped(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-15');

        $employment = $this->paid();
        $company = $employment->company;
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $this->configureBranch((int) $company->id);

        Http::fake([
            'erpapi.test/api/v1/cashier/cash_movement/employee-advance*' => Http::response($this->apiPayload(
                (string) $employment->employee_no,
                'CM-DUP',
            ), 200),
            'erpapi.test/api/v1/cashier/cash_movement/update-sync-status' => Http::response(['status' => true], 200),
        ]);

        $sync = app(AdvanceCashierSyncService::class);
        $rows = $sync->fetch('2026-12', (int) $company->id);
        $first = $sync->syncOne($rows[0], (int) $company->id, $officer);
        $this->assertTrue($first['success']);

        $again = $sync->syncOne($rows[0], (int) $company->id, $officer);
        $this->assertTrue($again['success']);
        $this->assertTrue($again['already_synced']);
        $this->assertSame($first['advance_id'], $again['advance_id']);
        $this->assertSame(1, SalaryAdvance::query()->where('cashier_code', 'CM-DUP')->count());
    }

    public function test_instalments_greater_than_one_converts_to_loan(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(LoanTypeSeeder::class);
        $this->travelTo('2026-12-15');

        $employment = $this->paid();
        $company = $employment->company;
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $this->configureBranch((int) $company->id);

        Http::fake([
            'erpapi.test/api/v1/cashier/cash_movement/employee-advance*' => Http::response($this->apiPayload(
                (string) $employment->employee_no,
                'CM-LOAN-3',
                9000.0,
                3,
            ), 200),
            'erpapi.test/api/v1/cashier/cash_movement/update-sync-status' => Http::response(['status' => true], 200),
        ]);

        $sync = app(AdvanceCashierSyncService::class);
        $rows = $sync->fetch('2026-12', (int) $company->id);
        $result = $sync->syncOne($rows[0], (int) $company->id, $officer);

        $this->assertTrue($result['success']);
        $advance = SalaryAdvance::query()->findOrFail($result['advance_id']);
        $this->assertSame(AdvanceStatus::CONVERTED, $advance->status);
        $this->assertNotNull($advance->converted_loan_id);

        $loan = Loan::query()->findOrFail($advance->converted_loan_id);
        $this->assertSame(3, (int) $loan->instalments);
        $this->assertCount(3, $loan->instalmentRows);
    }
}
