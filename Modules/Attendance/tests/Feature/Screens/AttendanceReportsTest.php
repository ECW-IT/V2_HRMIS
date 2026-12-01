<?php

namespace Modules\Attendance\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\DecisionLogKind;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Livewire\AttendanceReportsIndex;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Models\TimecardDecisionLog;
use Modules\Attendance\Services\TimecardService;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class AttendanceReportsTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_reports_hub_needs_timecard_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $user = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($user);

        $this->get(route('reports.attendance'))->assertForbidden();
    }

    public function test_hub_uses_reports_module_chrome(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $this->get(route('reports.attendance'))
            ->assertOk()
            ->assertSee('Attendance reports')
            ->assertSee('Employee reports');
    }

    public function test_present_absent_and_invalid_reports_run_and_download(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();

        $in = $this->profiled('2026-01-01', $company);
        $this->punch($in, '2026-12-10 08:00:00');

        $present = $this->profiled('2026-01-01', $company);
        $this->punch($present, '2026-12-10 08:00:00');
        $this->punch($present, '2026-12-10 17:00:00');

        $absent = $this->profiled('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'present')
            ->set('dateMode', 'daily')
            ->set('date', '2026-12-10')
            ->call('runReport')
            ->assertSet('error', null)
            ->assertSee($in->employee_no)
            ->assertSee($present->employee_no)
            ->assertDontSee($absent->employee_no)
            ->call('downloadPdf')
            ->assertFileDownloaded('employee-attendance-report-2026-12-10.pdf')
            ->call('downloadExcel')
            ->assertFileDownloaded('attendance-present-report.xlsx');

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'absent')
            ->set('date', '2026-12-10')
            ->call('runReport')
            ->assertSee($absent->employee_no)
            ->call('downloadPdf')
            ->assertFileDownloaded('employee-absent-report-2026-12-10.pdf');

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'invalid')
            ->set('date', '2026-12-10')
            ->call('runReport')
            ->assertSee($in->employee_no)
            ->assertDontSee($present->employee_no)
            ->assertDontSee($absent->employee_no)
            ->call('downloadPdf')
            ->assertFileDownloaded('incomplete-attendance-report-2026-12-10.pdf');
    }

    public function test_invalid_report_includes_too_little_presence(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $short = $this->profiled('2026-01-01', $company);
        $this->punch($short, '2026-12-01 08:00:00');
        $this->punch($short, '2026-12-01 10:00:00');
        app(TimecardService::class)->compute($short, '2026-12-01');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'invalid')
            ->set('dateMode', 'daily')
            ->set('date', '2026-12-01')
            ->call('runReport')
            ->assertSee('Too little presence')
            ->assertSee($short->employee_no);
    }

    public function test_ot_report_lists_timecard_ot(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);

        Timecard::factory()->create([
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'pay_period_id' => $period->id,
            'first_in' => '2026-12-01 08:00:00',
            'last_out' => '2026-12-01 19:00:00',
            'punch_count' => 2,
            'day_type' => DayType::FULL,
            'day_value' => 1,
            'ot_morning_minutes' => 0,
            'ot_evening_minutes' => 60,
            'ot_approved_minutes' => 60,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'ot')
            ->set('dateMode', 'range')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-01')
            ->call('runReport')
            ->assertSee($employment->employee_no)
            ->assertSee('Approved');
    }

    public function test_individual_summary_requires_employee_and_lists_days(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);

        Timecard::factory()->create([
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'pay_period_id' => $period->id,
            'first_in' => '2026-12-01 08:00:00',
            'last_out' => '2026-12-01 17:00:00',
            'punch_count' => 2,
            'day_type' => DayType::FULL,
            'day_value' => 1,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'summary')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-01')
            ->call('runReport')
            ->assertSet('error', 'Select an employee for the attendance summary.');

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'summary')
            ->set('employmentId', $employment->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-01')
            ->call('runReport')
            ->assertSet('error', null)
            ->assertSee('2026-12-01')
            ->assertSee('Full');
    }

    public function test_correction_report_lists_adjustments_and_decisions(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $user = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);

        $card = Timecard::factory()->create([
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'pay_period_id' => $period->id,
            'punch_count' => 1,
            'day_type' => DayType::NONE,
        ]);

        AttendanceAdjustment::factory()->create([
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'type' => AdjustmentType::ADD_PUNCH,
            'status' => AdjustmentStatus::APPROVED,
            'reason' => 'Forgot punch',
            'requested_by' => $user->id,
            'decided_by' => $user->id,
            'decided_at' => '2026-12-01 18:00:00',
        ]);

        TimecardDecisionLog::factory()->create([
            'timecard_id' => $card->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'kind' => DecisionLogKind::LATE_WAIVED->value,
            'old_value' => 15,
            'new_value' => 0,
            'reason' => 'Traffic',
            'user_id' => $user->id,
        ]);

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'correction')
            ->set('dateMode', 'range')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-01')
            ->call('runReport')
            ->assertSee('Adjustment')
            ->assertSee('Forgot punch')
            ->assertSee('Decision')
            ->assertSee('LATE_WAIVED');
    }

    private function punch(Employment $employment, string $at): void
    {
        Punch::factory()->create([
            'employment_id' => $employment->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => $at,
        ]);
    }
}
