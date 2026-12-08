<?php

namespace Modules\CoreHr\Tests\Feature;

use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Services\EmployeeDetailReportService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Models\LeaveType;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Database\Seeders\PayRuleSeeder;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;
use RuntimeException;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class EmployeeDetailReportServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_preserves_selected_column_order(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['status' => 'all'],
            ['nic', 'employee_no', 'status'],
            $user,
        );

        $this->assertSame(['NIC', 'Employee no.', 'Status'], $result['headings']);
        $this->assertSame($e->nic ?? $e->person->nic, $result['rows'][0][0]);
        $this->assertSame($e->employee_no, $result['rows'][0][1]);
    }

    public function test_period_required_when_attendance_or_leave_selected(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);
        $user = $this->loginAs('hr-manager', $c);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Select a month (YYYY-MM) for attendance or leave columns.');

        app(EmployeeDetailReportService::class)->run(
            $c,
            ['month' => ''],
            ['employee_no', 'worked_days'],
            $user,
        );
    }

    public function test_includes_payroll_and_attendance_when_period_exists(): void
    {
        $this->seed(PayComponentSeeder::class);
        $this->seed(PayRuleSeeder::class);
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        app(CompensationService::class)->set($e, '2026-01-01', [
            'basic_salary' => '42000.00',
            'ot_rate_mode' => OtRateMode::CALCULATED,
            'change_reason' => 'Opening',
        ]);
        $period = app(PayPeriodService::class)->ensure($c, 2026, 6);
        $this->summary($e, $period, ['worked_days' => 22]);

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['month' => '2026-06', 'status' => 'ACTIVE'],
            ['employee_no', 'basic_salary', 'worked_days'],
            $user,
        );

        $this->assertSame(['Employee no.', 'Basic salary', 'Worked days'], $result['headings']);
        $this->assertSame($e->employee_no, $result['rows'][0][0]);
        $this->assertSame('42,000.00', $result['rows'][0][1]);
        $this->assertSame('22.00', $result['rows'][0][2]);
    }

    public function test_includes_attendance_allowance_amount_from_tier(): void
    {
        $this->seed(PayComponentSeeder::class);
        $this->seed(PayRuleSeeder::class);
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        app(CompensationService::class)->set($e, '2026-01-01', [
            'basic_salary' => '42000.00',
            'ot_rate_mode' => OtRateMode::CALCULATED,
            'attendance_tier_code' => 'T1',
            'change_reason' => 'Opening',
        ]);

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $catalog = app(EmployeeDetailReportService::class)->columnCatalog($user);
        $this->assertArrayHasKey('attendance_allowance_amount', $catalog['payroll']);
        $this->assertSame('Attendance allowance amount', $catalog['payroll']['attendance_allowance_amount']);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['status' => 'ACTIVE'],
            ['employee_no', 'attendance_tier_code', 'attendance_allowance_amount'],
            $user,
        );

        $this->assertSame(
            ['Employee no.', 'Attendance tier', 'Attendance allowance amount'],
            $result['headings'],
        );
        $this->assertSame($e->employee_no, $result['rows'][0][0]);
        $this->assertSame('T1', $result['rows'][0][1]);
        $this->assertSame('5,000.00', $result['rows'][0][2]);
    }

    public function test_leave_columns_are_permission_and_catalog_gated(): void
    {
        $this->seed(LeaveSeeder::class);
        $c = $this->company();
        $this->hired('2026-01-01', $c);
        $officer = $this->loginAs('hr-officer', $c);
        $manager = $this->loginAs('hr-manager', $c);

        $officerCatalog = app(EmployeeDetailReportService::class)->columnCatalog($officer);
        $managerCatalog = app(EmployeeDetailReportService::class)->columnCatalog($manager);

        $this->assertArrayNotHasKey('basic_salary', $officerCatalog['payroll']);
        $this->assertSame([], $officerCatalog['payroll']);
        $this->assertArrayHasKey('basic_salary', $managerCatalog['payroll']);

        $ml = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->assertArrayHasKey('leave_balance_'.strtolower($ml->code), $managerCatalog['leave']);
    }

    public function test_includes_separate_earning_and_deduction_component_columns(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);

        PayComponent::factory()->create([
            'code' => 'PERF',
            'name' => 'Performance allowance',
            'kind' => ComponentKind::EARNING,
            'method' => CalcMethod::FIXED,
            'display_order' => 100,
        ]);
        PayComponent::factory()->create([
            'code' => 'TRAVEL',
            'name' => 'Travel allowance',
            'kind' => ComponentKind::EARNING,
            'method' => CalcMethod::FIXED,
            'display_order' => 110,
        ]);
        PayComponent::factory()->create([
            'code' => 'HOSTEL',
            'name' => 'Hostel',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 200,
        ]);

        $compensation = app(CompensationService::class);
        $compensation->addComponent($e, 'PERF', '2500.00', '2026-01-01');
        $compensation->addComponent($e, 'TRAVEL', '1500.00', '2026-01-01');
        $compensation->addComponent($e, 'HOSTEL', '150.00', '2026-01-01');

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $catalog = app(EmployeeDetailReportService::class)->columnCatalog($user);
        $this->assertArrayHasKey('pay_component_perf', $catalog['payroll']);
        $this->assertArrayHasKey('pay_component_travel', $catalog['payroll']);
        $this->assertArrayHasKey('pay_component_hostel', $catalog['payroll']);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['status' => 'ACTIVE'],
            ['employee_no', 'pay_component_perf', 'pay_component_travel', 'pay_component_hostel'],
            $user,
        );

        $this->assertSame(
            ['Employee no.', 'Performance allowance', 'Travel allowance', 'Hostel'],
            $result['headings'],
        );
        $this->assertSame($e->employee_no, $result['rows'][0][0]);
        $this->assertSame('2,500.00', $result['rows'][0][1]);
        $this->assertSame('1,500.00', $result['rows'][0][2]);
        $this->assertSame('150.00', $result['rows'][0][3]);
    }
}
