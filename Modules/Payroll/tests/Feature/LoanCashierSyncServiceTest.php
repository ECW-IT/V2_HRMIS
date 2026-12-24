<?php

namespace Modules\Payroll\Tests\Feature;

use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Payroll\Database\Seeders\LoanTypeSeeder;
use Modules\Payroll\Enums\LoanStatus;
use Modules\Payroll\Models\Loan;
use Modules\Payroll\Services\LoanCashierSyncService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LoanCashierSyncServiceTest extends TestCase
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
    private function apiPayload(string $empNo, string $code = 'CM-LOAN-1', float $amount = 12000.0): array
    {
        return [
            'status' => true,
            'data' => [[
                'id' => 201,
                'code' => $code,
                'remarks' => 'Cashier loan',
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
                'CM-LOAN-NEW',
            ), 200),
        ]);

        $rows = app(LoanCashierSyncService::class)->fetch('2026-12', (int) $company->id);

        $this->assertCount(1, $rows);
        $this->assertSame('new', $rows[0]['status']);
        $this->assertSame((int) $employment->id, $rows[0]['employment_id']);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'employee-advance')
                && $request['payment_category'] === 'loan';
        });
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
                $this->apiPayload('UNKNOWN-99', 'CM-LOAN-UNMATCH'),
                200,
            ),
        ]);

        $rows = app(LoanCashierSyncService::class)->fetch('2026-12', (int) $company->id);

        $this->assertCount(1, $rows);
        $this->assertSame('unmatched', $rows[0]['status']);
        $this->assertNull($rows[0]['employment_id']);
    }

    public function test_sync_creates_active_loan_with_schedule(): void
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
                'CM-LOAN-PAY',
            ), 200),
            'erpapi.test/api/v1/cashier/cash_movement/update-sync-status' => Http::response(['status' => true], 200),
        ]);

        $sync = app(LoanCashierSyncService::class);
        $rows = $sync->fetch('2026-12', (int) $company->id);
        $rows[0]['loan_type_code'] = 'STAFF';
        $rows[0]['instalments'] = 3;
        $result = $sync->syncOne($rows[0], (int) $company->id, $officer);

        $this->assertTrue($result['success']);
        $this->assertFalse($result['already_synced']);

        $loan = Loan::query()->findOrFail($result['loan_id']);
        $this->assertSame(LoanStatus::ACTIVE, $loan->status);
        $this->assertSame('12000.00', (string) $loan->amount);
        $this->assertSame(3, (int) $loan->instalments);
        $this->assertSame('CM-LOAN-PAY', $loan->cashier_code);
        $this->assertSame(201, (int) $loan->cashier_cash_movement_id);
        $this->assertSame('2026-12-05', $loan->paid_on->toDateString());
        $this->assertSame('2026-12-01', $loan->first_month->toDateString());
        $this->assertCount(3, $loan->instalmentRows);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'update-sync-status')
                && (int) $request['cash_movement_id'] === 201
                && (int) $request['sync_reference_id'] > 0;
        });
    }

    public function test_duplicate_cashier_code_is_skipped(): void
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
                'CM-LOAN-DUP',
            ), 200),
            'erpapi.test/api/v1/cashier/cash_movement/update-sync-status' => Http::response(['status' => true], 200),
        ]);

        $sync = app(LoanCashierSyncService::class);
        $rows = $sync->fetch('2026-12', (int) $company->id);
        $rows[0]['loan_type_code'] = 'STAFF';
        $rows[0]['instalments'] = 2;
        $first = $sync->syncOne($rows[0], (int) $company->id, $officer);
        $this->assertTrue($first['success']);

        $again = $sync->syncOne($rows[0], (int) $company->id, $officer);
        $this->assertTrue($again['success']);
        $this->assertTrue($again['already_synced']);
        $this->assertSame($first['loan_id'], $again['loan_id']);
        $this->assertSame(1, Loan::query()->where('cashier_code', 'CM-LOAN-DUP')->count());
    }

    public function test_missing_loan_type_or_instalments_fails_the_row(): void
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
                'CM-LOAN-REQ',
            ), 200),
        ]);

        $sync = app(LoanCashierSyncService::class);
        $rows = $sync->fetch('2026-12', (int) $company->id);

        $missingType = $sync->syncOne($rows[0], (int) $company->id, $officer);
        $this->assertFalse($missingType['success']);
        $this->assertSame('Select a loan type before syncing.', $missingType['message']);

        $rows[0]['loan_type_code'] = 'STAFF';
        $rows[0]['instalments'] = 0;
        $missingInstalments = $sync->syncOne($rows[0], (int) $company->id, $officer);
        $this->assertFalse($missingInstalments['success']);
        $this->assertSame('Instalments must be between 1 and 60.', $missingInstalments['message']);
        $this->assertSame(0, Loan::query()->count());
    }
}
