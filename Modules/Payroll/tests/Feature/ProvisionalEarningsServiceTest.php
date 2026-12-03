<?php

namespace Modules\Payroll\Tests\Feature;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Calendar\Services\PayPeriodService;
use Modules\Payroll\Services\ProvisionalEarningsService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class ProvisionalEarningsServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private ProvisionalEarningsService $svc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->svc = app(ProvisionalEarningsService::class);
        $this->travelTo('2026-12-15');
    }

    public function test_now_earning_uses_live_attendance_when_period_open(): void
    {
        $e = $this->paid();
        $period = app(PayPeriodService::class)->ensure($e->company, 2026, 12);

        $this->assertSame(0, PeriodTimeSummary::query()->count());

        $earning = $this->svc->nowEarning($e, $period);
        $this->assertNotNull($earning);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $earning);
        $this->assertSame(0, PeriodTimeSummary::query()->count());
    }

    public function test_rows_for_period_includes_employee_and_earning(): void
    {
        $e = $this->paid();
        $period = app(PayPeriodService::class)->ensure($e->company, 2026, 12);

        $rows = $this->svc->rowsForPeriod($period);

        $this->assertNotEmpty($rows);
        $match = collect($rows)->firstWhere('employment_id', $e->id);
        $this->assertNotNull($match);
        $this->assertSame((string) $e->employee_no, $match['employee_no']);
        $this->assertNotNull($match['now_earning']);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $match['now_earning']);
        $this->assertSame(0, PeriodTimeSummary::query()->count());
    }

    public function test_now_earning_breakdown_includes_pay_lines_and_attendance(): void
    {
        $e = $this->paid();
        $period = app(PayPeriodService::class)->ensure($e->company, 2026, 12);

        $breakdown = $this->svc->nowEarningBreakdown($e, $period);

        $this->assertNotNull($breakdown);
        $this->assertArrayHasKey('net', $breakdown);
        $this->assertArrayHasKey('gross', $breakdown);
        $this->assertArrayHasKey('total_deductions', $breakdown);
        $this->assertNotEmpty($breakdown['lines']);
        $this->assertCount(1, $breakdown['attendance']);
        $this->assertSame('Worked days', $breakdown['attendance'][0]['label']);
        $kinds = array_column($breakdown['lines'], 'kind');
        $this->assertNotContains('EMPLOYER', $kinds);
    }
}
