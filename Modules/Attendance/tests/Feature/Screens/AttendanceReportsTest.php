<?php

namespace Modules\Attendance\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\AttendanceMode;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Livewire\AttendanceReportsIndex;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Services\TimecardService;
use Modules\Attendance\Services\TimeProfileService;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\OrgUnit;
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

        Livewire::test(AttendanceReportsIndex::class)
            ->assertDontSee('Date mode')
            ->assertDontSeeHtml('wire:model.live="dateMode"')
            ->assertSee('From')
            ->assertSee('To')
            ->assertSee('Present report')
            ->assertSee('Absent report')
            ->assertSee('Incomplete report')
            ->assertSee('OT report')
            ->assertSee('Attendance summary individual')
            ->assertDontSee('Correction report')
            ->assertSet('dateFrom', '2026-12-10')
            ->assertSet('dateTo', '2026-12-10')
            ->assertSeeHtml('md:grid-cols-4')
            ->assertDontSeeHtml('md:grid-cols-3')
            ->assertDontSeeHtml('md:col-span-2');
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
            ->set('dateFrom', '2026-12-10')
            ->set('dateTo', '2026-12-10')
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
            ->set('dateFrom', '2026-12-10')
            ->set('dateTo', '2026-12-10')
            ->call('runReport')
            ->assertSee($absent->employee_no)
            ->call('downloadPdf')
            ->assertFileDownloaded('employee-absent-report-2026-12-10.pdf');

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'invalid')
            ->set('dateFrom', '2026-12-10')
            ->set('dateTo', '2026-12-10')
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
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-01')
            ->call('runReport')
            ->assertSee('Incomplete')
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
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-01')
            ->call('runReport')
            ->assertSee($employment->employee_no)
            ->assertSee('1h 0m')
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

    public function test_individual_summary_counts_only_full_and_half_days(): void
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
        Timecard::factory()->create([
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-02',
            'pay_period_id' => $period->id,
            'first_in' => '2026-12-02 08:00:00',
            'last_out' => '2026-12-02 14:00:00',
            'punch_count' => 2,
            'day_type' => DayType::HALF,
            'day_value' => 0.5,
        ]);
        Timecard::factory()->create([
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-03',
            'pay_period_id' => $period->id,
            'first_in' => '2026-12-03 10:30:00',
            'last_out' => '2026-12-03 14:00:00',
            'punch_count' => 2,
            'day_type' => DayType::SHORT,
            'day_value' => 0.25,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'summary')
            ->set('employmentId', $employment->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-03')
            ->call('runReport')
            ->assertSet('error', null)
            ->assertSee('1.50');
    }

    public function test_individual_summary_displays_leave_days_and_counts_present_leave(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(LeaveSeeder::class);
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $user = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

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

        $med = LeaveType::query()->where('code', 'MED')->firstOrFail();
        $dayOff = LeaveType::query()->where('code', 'DO')->firstOrFail();
        $svc = app(LeaveService::class);
        $svc->request($employment, $med->id, '2026-12-02', LeavePortion::FULL, $user);
        $svc->request($employment, $dayOff->id, '2026-12-03', LeavePortion::FULL, $user);

        Livewire::test(AttendanceReportsIndex::class)
            ->set('reportType', 'summary')
            ->set('employmentId', $employment->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-03')
            ->call('runReport')
            ->assertSet('error', null)
            ->assertSee('Medical leave')
            ->assertSee('Day off')
            ->assertSee('Leave: 2.00')
            ->assertSee('2.00');
    }

    public function test_correction_report_is_hidden(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(AttendanceReportsIndex::class)
            ->assertDontSee('Correction report')
            ->assertDontSeeHtml('value="correction"')
            ->set('reportType', 'correction')
            ->assertSet('reportType', 'present');
    }

    public function test_present_report_filters_calling_name_and_department(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $sales = OrgUnit::factory()->create(['company_id' => $company->id, 'name' => 'Sales']);
        $accounts = OrgUnit::factory()->create(['company_id' => $company->id, 'name' => 'Accounts']);

        $nimal = $this->profiledIn($company, 'Nimal', $sales);
        $kamal = $this->profiledIn($company, 'Kamal', $accounts);
        $this->punch($nimal, '2026-12-10 08:00:00');
        $this->punch($nimal, '2026-12-10 17:00:00');
        $this->punch($kamal, '2026-12-10 08:00:00');
        $this->punch($kamal, '2026-12-10 17:00:00');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $screen = Livewire::test(AttendanceReportsIndex::class)
            ->assertSee('Department')
            ->assertSee('Emp name')
            ->assertDontSeeHtml('id="callingName"')
            ->assertSeeHtml('<select id="departmentId"')
            ->assertDontSeeHtml('id="employeeNo"')
            ->assertSeeHtml('role="combobox"')
            ->assertSeeHtml('Search employee no or calling name')
            ->assertSee($nimal->employee_no.' — Nimal')
            ->assertSee($kamal->employee_no.' — Kamal')
            ->assertDontSeeHtml('wire:model="orgUnitId"')
            ->assertDontSee('Org unit')
            ->set('reportType', 'present')
            ->set('dateFrom', '2026-12-10')
            ->set('dateTo', '2026-12-10')
            ->set('employmentId', $nimal->id)
            ->call('runReport');
        $this->assertReportRowsContain($screen->get('rows'), $nimal->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $kamal->employee_no);
        $screen->set('employmentId', null)
            ->set('departmentId', $accounts->id)
            ->call('runReport')
            ->assertSeeHtml('overflow-auto')
            ->assertSeeHtml('max-h-[70vh]');
        $this->assertReportRowsContain($screen->get('rows'), $kamal->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $nimal->employee_no);
    }

    public function test_present_report_filters_emp_name(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $sales = OrgUnit::factory()->create(['company_id' => $company->id, 'name' => 'Sales']);

        $nimal = $this->profiledIn($company, 'Nimal', $sales, 'ECW 901');
        $kamal = $this->profiledIn($company, 'Kamal', $sales, 'ECW 902');
        $this->punch($nimal, '2026-12-10 08:00:00');
        $this->punch($nimal, '2026-12-10 17:00:00');
        $this->punch($kamal, '2026-12-10 08:00:00');
        $this->punch($kamal, '2026-12-10 17:00:00');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $screen = Livewire::test(AttendanceReportsIndex::class)
            ->assertSee('Emp name')
            ->assertDontSeeHtml('id="employeeNo"')
            ->assertDontSeeHtml('id="callingName"')
            ->assertSeeHtml('role="combobox"')
            ->assertSeeHtml('Search employee no or calling name')
            ->assertSee('ECW 901 — Nimal')
            ->assertSee('ECW 902 — Kamal')
            ->assertSeeHtml('<select id="departmentId"');

        foreach (['present', 'absent', 'invalid', 'ot', 'summary'] as $type) {
            $screen->set('reportType', $type)
                ->assertSee('Emp name')
                ->assertSeeHtml('Search employee no or calling name')
                ->assertSee('ECW 901 — Nimal')
                ->assertDontSeeHtml('id="callingName"');
        }

        $screen->set('reportType', 'present')
            ->set('dateFrom', '2026-12-10')
            ->set('dateTo', '2026-12-10')
            ->set('employmentId', $nimal->id)
            ->call('runReport');
        $this->assertReportRowsContain($screen->get('rows'), 'ECW 901');
        $this->assertReportRowsDoNotContain($screen->get('rows'), 'ECW 902');
    }

    /** @param  list<list<mixed>>  $rows */
    private function assertReportRowsContain(array $rows, string $value): void
    {
        $this->assertTrue(
            collect($rows)->flatten()->contains(fn ($cell) => (string) $cell === $value),
            'Expected report rows to contain '.$value,
        );
    }

    /** @param  list<list<mixed>>  $rows */
    private function assertReportRowsDoNotContain(array $rows, string $value): void
    {
        $this->assertFalse(
            collect($rows)->flatten()->contains(fn ($cell) => (string) $cell === $value),
            'Expected report rows not to contain '.$value,
        );
    }

    private function profiledIn(Company $company, string $callingName, OrgUnit $department, string $employeeNo = ''): Employment
    {
        $employment = app(EmploymentService::class)->hire(
            $this->person(['calling_name' => $callingName]),
            $company,
            $employeeNo !== '' ? $this->emp(['employee_no' => $employeeNo]) : $this->emp(),
            $this->asg($company, ['org_unit_id' => $department->id]),
        );
        $shiftId = $this->shift()->id;
        app(TimeProfileService::class)->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $shiftId,
            'attendance_mode' => AttendanceMode::PUNCH,
            'ot_mode' => OtMode::NONE,
            'late_deduction' => false,
        ]);

        return $employment->fresh();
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
