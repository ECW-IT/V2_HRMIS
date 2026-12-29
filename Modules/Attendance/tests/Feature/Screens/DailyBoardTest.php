<?php

namespace Modules\Attendance\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Livewire\DailyBoard;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Services\DailyAttendanceReportService;
use Modules\Attendance\Services\TimecardService;
use Modules\Attendance\Support\OtHours;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Tests\Support\HrFixtures;
use Tests\Support\PeriodSummaryHelpers;
use Tests\TestCase;

class DailyBoardTest extends TestCase
{
    use HrFixtures;
    use PeriodSummaryHelpers;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_board_needs_timecard_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $user = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($user);

        $this->get(route('attendance.board'))->assertForbidden();
    }

    public function test_today_shows_in_for_one_punch_and_present_for_two(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $in = $this->profiled('2026-01-01', $company);
        $present = $this->profiled('2026-01-01', $company);
        $absent = $this->profiled('2026-01-01', $company);
        $this->punch($in, '2026-12-10 08:00:00');
        $this->punch($present, '2026-12-10 07:55:00');
        $this->punch($present, '2026-12-10 08:50:00');
        $this->loginAs('hr-manager', $company);

        $html = Livewire::test(DailyBoard::class)->html();

        $this->assertMatchesRegularExpression('/'.preg_quote($in->person->name_with_initials, '/').'.{0,400}In/s', $html);
        $this->assertMatchesRegularExpression('/'.preg_quote($present->person->name_with_initials, '/').'.{0,400}Present/s', $html);
        $this->assertMatchesRegularExpression('/'.preg_quote($absent->person->name_with_initials, '/').'.{0,400}Absent/s', $html);
        $this->assertStringContainsString('bg-red-50', $html);
        $this->assertStringContainsString('bg-red-100', $html);
        $this->assertMatchesRegularExpression('/Today attendance.{0,120}>\s*2\s*</s', $html);
        $this->assertMatchesRegularExpression('/Included employees.{0,120}>\s*3\s*</s', $html);
        $this->assertTrue(strpos($html, 'Today attendance') < strpos($html, 'Included employees'));
        $this->assertTrue(strpos($html, 'Included employees') < strpos($html, '>Present</div>'));
    }

    public function test_past_date_reads_timecards_and_shows_missing_punch(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $this->punch($employment, '2026-12-01 08:00:00');
        app(TimecardService::class)->compute($employment, '2026-12-01');
        $this->loginAs('hr-manager', $company);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSee('Incomplete');
    }

    public function test_too_little_presence_is_highlighted_on_the_board(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $this->punch($employment, '2026-12-01 08:00:00');
        $this->punch($employment, '2026-12-01 10:00:00');
        app(TimecardService::class)->compute($employment, '2026-12-01');
        $this->loginAs('hr-manager', $company);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSee('Incomplete')
            ->assertSeeHtml('bg-amber-50')
            ->assertSeeHtml('bg-amber-100');
    }

    public function test_employee_on_approved_leave_shows_on_leave(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(LeaveSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $user = $this->loginAs('hr-manager', $company);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        app(LeaveService::class)->request($employment, $type->id, '2026-12-10', LeavePortion::FULL, $user, ['pre_approved' => true]);

        Livewire::test(DailyBoard::class)
            ->assertSee('On leave')
            ->assertSeeHtml('bg-blue-50')
            ->assertSeeHtml('bg-blue-100');
    }

    public function test_leave_with_punch_shows_as_attended_not_on_leave(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(LeaveSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $employment->person->update(['name_with_initials' => 'H. Punched Leave']);
        $user = $this->loginAs('hr-manager', $company);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        app(LeaveService::class)->request(
            $employment,
            $type->id,
            '2026-12-10',
            LeavePortion::FULL,
            $user,
            ['pre_approved' => true, 'reason' => 'Should not matter'],
        );
        $this->punch($employment, '2026-12-10 08:00:00');

        $html = Livewire::test(DailyBoard::class)->html();
        $this->assertMatchesRegularExpression('/'.preg_quote('H. Punched Leave', '/').'.{0,400}In/s', $html);
        $this->assertDoesNotMatchRegularExpression('/'.preg_quote('H. Punched Leave', '/').'.{0,400}On leave/s', $html);
        $this->assertStringContainsString('08:00', $html);
        $this->assertSame(
            LeaveStatus::CANCELLED,
            LeaveRequest::query()->where('employment_id', $employment->id)->value('status'),
        );

        $report = app(DailyAttendanceReportService::class)->build('2026-12-10');
        $listed = collect($report['groups'])->flatMap(fn (array $group) => $group['employees'])->keyBy('employee_no');
        $this->assertArrayNotHasKey($employment->employee_no, $listed->all());
        $this->assertSame(1, $report['totals']['full_count']);
        $this->assertSame(0, $report['totals']['absent_count']);
    }

    public function test_board_is_limited_to_the_selected_company_and_org_unit(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $a = $this->company();
        $b = $this->company();
        $home = $this->profiled('2026-01-01', $a);
        $otherUnit = $this->profiled('2026-01-01', $a);
        $otherCompany = $this->profiled('2026-01-01', $b);
        $this->loginAs('hr-manager', $a, $b);
        CompanyContext::set($a->id);

        Livewire::test(DailyBoard::class)
            ->set('orgUnitId', (string) $home->currentAssignment()->org_unit_id)
            ->assertSee($home->person->name_with_initials)
            ->assertDontSee($otherUnit->person->name_with_initials)
            ->assertDontSee($otherCompany->person->name_with_initials);
    }

    public function test_attendance_report_groups_by_section_with_absent_rate_and_leave_remark(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(LeaveSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $company = $this->company();
        $section = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Paint Section',
            'is_active' => true,
        ]);

        $present = $this->profiled('2026-01-01', $company);
        $present->person->update(['calling_name' => 'Kamal', 'name_with_initials' => 'K. Present']);
        $present->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($present, '2026-12-10 08:00:00');
        $this->punch($present, '2026-12-10 17:00:00');

        $absent = $this->profiled('2026-01-01', $company);
        $absent->person->update(['calling_name' => 'Nimal', 'name_with_initials' => 'N. Absent']);
        $absent->currentAssignment()->update(['org_unit_id' => $section->id]);

        $onLeave = $this->profiled('2026-01-01', $company);
        $onLeave->person->update(['calling_name' => 'Sunil', 'name_with_initials' => 'S. Leave']);
        $onLeave->currentAssignment()->update(['org_unit_id' => $section->id]);
        $user = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        app(LeaveService::class)->request(
            $onLeave,
            $type->id,
            '2026-12-10',
            LeavePortion::FULL,
            $user,
            ['pre_approved' => true, 'reason' => 'Family function'],
        );

        $report = app(DailyAttendanceReportService::class)->build('2026-12-10');

        $this->assertSame('Department (All)', $report['scope_label']);
        $this->assertCount(1, $report['groups']);
        $this->assertSame('Paint Section', $report['groups'][0]['name']);
        $this->assertSame(3, $report['groups'][0]['full_count']);
        $this->assertSame(2, $report['groups'][0]['absent_count']);
        $this->assertSame('66.7', $report['groups'][0]['absent_rate']);
        $this->assertSame(3, $report['totals']['full_count']);
        $this->assertSame(2, $report['totals']['absent_count']);
        $this->assertSame('66.7', $report['totals']['absent_rate']);

        $byNo = collect($report['groups'][0]['employees'])->keyBy('employee_no');
        $this->assertCount(2, $byNo);
        $this->assertArrayNotHasKey($present->employee_no, $byNo->all());
        $this->assertSame('Nimal', $byNo[$absent->employee_no]['name']);
        $this->assertSame('Absent', $byNo[$absent->employee_no]['absent_leave']);
        $this->assertSame('Monthly Leave', $byNo[$onLeave->employee_no]['absent_leave']);
        $this->assertSame('Family function', $byNo[$onLeave->employee_no]['remark']);
    }

    public function test_board_downloads_attendance_report_pdf(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $this->profiled('2026-01-01', $company);
        $this->loginAs('hr-manager', $company);

        Livewire::test(DailyBoard::class)
            ->call('downloadReport')
            ->assertFileDownloaded('employee-absent-report-2026-12-10.pdf');
    }

    public function test_present_report_lists_in_employees_with_first_in_and_last_out(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $section = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'IT Section',
            'is_active' => true,
        ]);

        $in = $this->profiled('2026-01-01', $company);
        $in->person->update(['calling_name' => 'In Emp']);
        $in->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($in, '2026-12-10 08:00:00');

        $present = $this->profiled('2026-01-01', $company);
        $present->person->update(['calling_name' => 'Present Emp']);
        $present->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($present, '2026-12-10 07:55:00');
        $this->punch($present, '2026-12-10 17:05:00');

        $absent = $this->profiled('2026-01-01', $company);
        $absent->person->update(['calling_name' => 'Absent Emp']);
        $absent->currentAssignment()->update(['org_unit_id' => $section->id]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $report = app(DailyAttendanceReportService::class)->buildPresent('2026-12-10');

        $this->assertSame(3, $report['totals']['full_count']);
        $this->assertSame(2, $report['totals']['present_count']);
        $this->assertSame('66.7', $report['totals']['present_rate']);

        $byNo = collect($report['groups'][0]['employees'])->keyBy('employee_no');
        $this->assertCount(2, $byNo);
        $this->assertArrayNotHasKey($absent->employee_no, $byNo->all());
        $this->assertSame('In', $byNo[$in->employee_no]['status']);
        $this->assertSame('08:00', $byNo[$in->employee_no]['first_in']);
        $this->assertSame('', $byNo[$in->employee_no]['last_out']);
        $this->assertSame('Present', $byNo[$present->employee_no]['status']);
        $this->assertSame('07:55', $byNo[$present->employee_no]['first_in']);
        $this->assertSame('17:05', $byNo[$present->employee_no]['last_out']);

        Livewire::test(DailyBoard::class)
            ->call('downloadAttendanceReport')
            ->assertFileDownloaded('employee-attendance-report-2026-12-10.pdf');
    }

    public function test_incomplete_report_lists_missing_in_or_out_excluding_present_absent_leave(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $section = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Store Section',
            'is_active' => true,
        ]);

        $incomplete = $this->profiled('2026-01-01', $company);
        $incomplete->person->update(['calling_name' => 'Only In']);
        $incomplete->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($incomplete, '2026-12-10 08:00:00');

        $complete = $this->profiled('2026-01-01', $company);
        $complete->person->update(['calling_name' => 'Full Day']);
        $complete->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($complete, '2026-12-10 08:00:00');
        $this->punch($complete, '2026-12-10 17:00:00');

        $absent = $this->profiled('2026-01-01', $company);
        $absent->person->update(['calling_name' => 'No Punch']);
        $absent->currentAssignment()->update(['org_unit_id' => $section->id]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $report = app(DailyAttendanceReportService::class)->buildIncomplete('2026-12-10');

        $this->assertSame(3, $report['totals']['full_count']);
        $this->assertSame(1, $report['totals']['incomplete_count']);
        $byNo = collect($report['groups'][0]['employees'])->keyBy('employee_no');
        $this->assertCount(1, $byNo);
        $this->assertSame('In', $byNo[$incomplete->employee_no]['status']);
        $this->assertSame('08:00', $byNo[$incomplete->employee_no]['first_in']);
        $this->assertSame('', $byNo[$incomplete->employee_no]['last_out']);
        $this->assertArrayNotHasKey($complete->employee_no, $byNo->all());
        $this->assertArrayNotHasKey($absent->employee_no, $byNo->all());

        Livewire::test(DailyBoard::class)
            ->call('downloadIncompleteReport')
            ->assertFileDownloaded('incomplete-attendance-report-2026-12-10.pdf');
    }

    public function test_board_shows_day_value_as_full_half_or_incomplete(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $full = $this->profiled('2026-01-01', $company);
        $half = $this->profiled('2026-01-01', $company);
        $incomplete = $this->profiled('2026-01-01', $company);
        $this->punch($full, '2026-12-01 08:00:00');
        $this->punch($full, '2026-12-01 17:00:00');
        $this->punch($half, '2026-12-01 08:00:00');
        $this->punch($half, '2026-12-01 14:00:00');
        $this->punch($incomplete, '2026-12-01 08:00:00');
        app(TimecardService::class)->compute($full, '2026-12-01');
        app(TimecardService::class)->compute($half, '2026-12-01');
        app(TimecardService::class)->compute($incomplete, '2026-12-01');
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $html = Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSee('Day value')
            ->html();

        $this->assertMatchesRegularExpression('/'.preg_quote($full->employee_no, '/').'.{0,1200}Full/s', $html);
        $this->assertMatchesRegularExpression('/'.preg_quote($half->employee_no, '/').'.{0,1200}Half/s', $html);
        $this->assertMatchesRegularExpression('/'.preg_quote($incomplete->employee_no, '/').'.{0,1200}Incomplete/s', $html);
    }

    public function test_board_shows_late_total_and_view_opens_the_timecard_page(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['late_deduction' => true]);
        $this->punch($employment, '2026-12-01 08:36:00');
        $this->punch($employment, '2026-12-01 16:30:00');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSee('Late total')
            ->assertSeeHtml('>60</td>')
            ->assertDontSee('Morning late')
            ->assertDontSee('Evening late')
            ->assertDontSee('Attendance details')
            ->assertSeeHtml(route('attendance.timecards.show', $employment->id).'?month=2026-12')
            ->assertSee('View');
    }

    public function test_board_shows_ot_total_and_view_opens_the_timecard_page(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::BOTH]);
        $this->punch($employment, '2026-12-01 07:00:00');
        $this->punch($employment, '2026-12-01 19:00:00');
        app(TimecardService::class)->compute($employment, '2026-12-01');

        $card = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();

        $this->assertGreaterThan(0, (int) $card->ot_morning_minutes);
        $this->assertGreaterThan(0, (int) $card->ot_evening_minutes);
        $otTotal = OtHours::display((int) $card->ot_morning_minutes + (int) $card->ot_evening_minutes);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSee('OT total')
            ->assertSeeHtml('>'.$otTotal.'</td>')
            ->assertDontSee('Morning OT')
            ->assertDontSee('Evening OT')
            ->assertDontSee('Attendance details')
            ->assertSeeHtml(route('attendance.timecards.show', $employment->id).'?month=2026-12')
            ->assertSee('View');
    }

    public function test_board_shows_super_ot_first_and_last_punch_after_shift_end(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $this->allowSuperOt($company);
        $shift = $this->shift(['breaks' => []]);
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING, 'shift_id' => $shift->id]);
        $this->punch($employment, '2026-12-01 08:00:00');
        $this->punch($employment, '2026-12-01 17:00:00');
        $this->punch($employment, '2026-12-01 18:00:00');
        $this->punch($employment, '2026-12-01 20:30:00');
        app(TimecardService::class)->compute($employment, '2026-12-01');

        $card = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();

        $this->assertSame(150, (int) $card->super_ot_minutes);
        $this->assertSame('18:00', $card->super_ot_from?->timezone(config('app.timezone'))->format('H:i'));
        $this->assertSame('20:30', $card->super_ot_to?->timezone(config('app.timezone'))->format('H:i'));

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSee('Super OT first')
            ->assertSee('Super OT last')
            ->assertSeeHtml('>18:00</td>')
            ->assertSeeHtml('>20:30</td>')
            ->assertSeeHtml('>'.OtHours::display(150).'</td>');
    }

    public function test_board_shows_super_ot_rounded_down_to_thirty_minutes(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $this->allowSuperOt($company);
        $shift = $this->shift(['breaks' => []]);
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING, 'shift_id' => $shift->id]);
        $this->punch($employment, '2026-12-01 08:00:00');
        $this->punch($employment, '2026-12-01 17:00:00');
        $this->punch($employment, '2026-12-01 18:00:00');
        $this->punch($employment, '2026-12-01 20:20:00');
        app(TimecardService::class)->compute($employment, '2026-12-01');

        $card = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();

        $this->assertSame(120, (int) $card->super_ot_minutes);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSeeHtml('>'.OtHours::display(120).'</td>');
    }

    public function test_board_shows_evening_late_when_late_deduction_is_off(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $shift = $this->shift([
            'start_time' => '08:30:00',
            'end_time' => '17:30:00',
            'late_from' => '08:36:00',
            'morning_cutoff' => '10:30:00',
            'half_day_from' => '12:30:00',
            'early_leave_from' => '15:30:00',
        ]);
        $employment = $this->profiled('2026-01-01', $company, [
            'shift_id' => $shift->id,
            'late_deduction' => false,
        ]);
        $this->punch($employment, '2026-12-01 08:30:00');
        $this->punch($employment, '2026-12-01 17:00:00');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSeeHtml('>30</td>');

        $this->assertDatabaseHas('timecards', [
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'late_in_minutes' => 0,
            'early_out_minutes' => 30,
            'short_leave' => 1,
        ]);
    }

    public function test_board_hides_evening_late_when_evening_late_is_off(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, [
            'late_deduction' => true,
            'evening_late' => false,
        ]);
        $this->punch($employment, '2026-12-01 08:36:00');
        $this->punch($employment, '2026-12-01 16:30:00');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSeeHtml('>30</td>');

        $this->assertDatabaseHas('timecards', [
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'late_in_minutes' => 30,
            'early_out_minutes' => 0,
            'short_leave' => 1,
        ]);
    }

    public function test_board_sync_computes_timecard_when_punches_exist_without_card(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['late_deduction' => true]);
        $this->punch($employment, '2026-12-01 08:36:00');
        $this->punch($employment, '2026-12-01 16:30:00');

        $this->assertDatabaseMissing('timecards', [
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSeeHtml('>60</td>');

        $this->assertDatabaseHas('timecards', [
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'late_in_minutes' => 30,
            'early_out_minutes' => 30,
        ]);
    }

    public function test_board_recomputes_existing_card_with_stale_evening_late(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $shift = $this->shift([
            'start_time' => '08:30:00',
            'end_time' => '17:30:00',
            'late_from' => '08:36:00',
            'morning_cutoff' => '10:30:00',
            'half_day_from' => '12:30:00',
            'early_leave_from' => '15:30:00',
        ]);
        $employment = $this->profiled('2026-01-01', $company, [
            'shift_id' => $shift->id,
            'late_deduction' => false,
        ]);
        $this->punch($employment, '2026-12-01 08:30:00');
        $this->punch($employment, '2026-12-01 17:00:00');

        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        // Stale after a missed second-punch recompute (punch_count lag).
        Timecard::factory()->create([
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'pay_period_id' => $period->id,
            'shift_id' => $shift->id,
            'first_in' => '2026-12-01 08:30:00',
            'last_out' => null,
            'punch_count' => 1,
            'day_type' => DayType::FULL,
            'day_value' => 1,
            'short_leave' => true,
            'late_in_minutes' => 0,
            'early_out_minutes' => 0,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSeeHtml('>30</td>');

        $this->assertDatabaseHas('timecards', [
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'early_out_minutes' => 30,
        ]);
    }

    public function test_board_recomputes_stale_morning_late_when_punches_are_unchanged(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $shift = $this->shift([
            'start_time' => '08:30:00',
            'end_time' => '17:30:00',
            'late_from' => '08:30:00',
            'morning_cutoff' => '10:30:00',
            'half_day_from' => '12:30:00',
            'early_leave_from' => '15:30:00',
        ]);
        $employment = $this->profiled('2026-01-01', $company, [
            'shift_id' => $shift->id,
            'late_deduction' => true,
        ]);
        $this->punch($employment, '2026-12-01 08:30:41');
        $this->punch($employment, '2026-12-01 17:30:00');

        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        Timecard::factory()->create([
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'pay_period_id' => $period->id,
            'shift_id' => $shift->id,
            'first_in' => '2026-12-01 08:30:41',
            'last_out' => '2026-12-01 17:30:00',
            'punch_count' => 2,
            'day_type' => DayType::FULL,
            'day_value' => 1,
            'short_leave' => false,
            'late_in_minutes' => 1,
            'early_out_minutes' => 0,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSee('08:30')
            ->assertDontSeeHtml('>1</td>');

        $this->assertDatabaseHas('timecards', [
            'employment_id' => $employment->id,
            'work_date' => '2026-12-01',
            'late_in_minutes' => 0,
        ]);
    }

    public function test_board_clears_late_waiver_when_late_minutes_change_and_allows_reapproval(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['late_deduction' => true]);
        $this->punch($employment, '2026-12-01 08:36:00');
        $this->punch($employment, '2026-12-01 17:00:00');
        $card = app(TimecardService::class)->compute($employment, '2026-12-01');
        $card->forceFill(['late_waived' => true, 'late_in_minutes' => 31])->save();

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSeeHtml('>30</td>');

        $card = $card->fresh();
        $this->assertSame(30, (int) $card->late_in_minutes);
        $this->assertFalse((bool) $card->late_waived);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->set('selected', [$employment->id.'|2026-12-01'])
            ->call('completeDate')
            ->assertSet('error', '');

        $fresh = $card->fresh();
        $this->assertFalse((bool) $fresh->late_waived);
        $this->assertSame(30, (int) $fresh->late_approved_minutes);
    }

    public function test_incomplete_report_includes_too_little_presence_with_both_times(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $section = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Short Section',
            'is_active' => true,
        ]);

        $short = $this->profiled('2026-01-01', $company);
        $short->person->update(['calling_name' => 'Short Stay']);
        $short->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($short, '2026-12-01 08:00:00');
        $this->punch($short, '2026-12-01 10:00:00');
        app(TimecardService::class)->compute($short, '2026-12-01');

        $present = $this->profiled('2026-01-01', $company);
        $present->person->update(['calling_name' => 'Full Present']);
        $present->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($present, '2026-12-01 08:00:00');
        $this->punch($present, '2026-12-01 17:00:00');
        app(TimecardService::class)->compute($present, '2026-12-01');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $report = app(DailyAttendanceReportService::class)->buildIncomplete('2026-12-01');
        $byNo = collect($report['groups'][0]['employees'])->keyBy('employee_no');

        $this->assertSame(2, $report['totals']['full_count']);
        $this->assertSame(1, $report['totals']['incomplete_count']);
        $this->assertSame('Incomplete', $byNo[$short->employee_no]['status']);
        $this->assertSame('08:00', $byNo[$short->employee_no]['first_in']);
        $this->assertSame('10:00', $byNo[$short->employee_no]['last_out']);
        $this->assertArrayNotHasKey($present->employee_no, $byNo->all());
    }

    public function test_incomplete_report_includes_super_ot_incomplete(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $this->allowSuperOt($company);
        $section = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Super OT Section',
            'is_active' => true,
        ]);
        $shift = $this->shift(['breaks' => []]);

        $superOt = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING, 'shift_id' => $shift->id]);
        $superOt->person->update(['calling_name' => 'Super OT Open']);
        $superOt->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($superOt, '2026-12-01 08:00:00');
        $this->punch($superOt, '2026-12-01 17:00:00');
        $this->punch($superOt, '2026-12-01 18:00:00');
        app(TimecardService::class)->compute($superOt, '2026-12-01');

        $complete = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING, 'shift_id' => $shift->id]);
        $complete->person->update(['calling_name' => 'Super OT Done']);
        $complete->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($complete, '2026-12-01 08:00:00');
        $this->punch($complete, '2026-12-01 17:00:00');
        $this->punch($complete, '2026-12-01 18:00:00');
        $this->punch($complete, '2026-12-01 20:30:00');
        app(TimecardService::class)->compute($complete, '2026-12-01');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $report = app(DailyAttendanceReportService::class)->buildIncomplete('2026-12-01');
        $byNo = collect($report['groups'][0]['employees'])->keyBy('employee_no');

        $this->assertSame(1, $report['totals']['incomplete_count']);
        $this->assertSame('Super OT incomplete', $byNo[$superOt->employee_no]['status']);
        $this->assertSame('18:00', $byNo[$superOt->employee_no]['super_ot_first']);
        $this->assertSame('', $byNo[$superOt->employee_no]['super_ot_last']);
        $this->assertArrayNotHasKey($complete->employee_no, $byNo->all());
    }

    public function test_complete_date_shows_incomplete_employee_nos_and_waits_for_yes(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $incomplete = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->punch($incomplete, '2026-12-01 08:00:00');
        app(TimecardService::class)->compute($incomplete, '2026-12-01');

        $withOt = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->work($withOt, ['2026-12-01' => ['08:00', '19:00']]);
        $otCard = Timecard::query()
            ->where('employment_id', $withOt->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();
        $this->assertNull($otCard->ot_approved_minutes);
        $this->assertGreaterThan(0, (int) $otCard->ot_evening_minutes);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->assertSee('Edit')
            ->call('completeDate')
            ->assertSet('showIncompleteModal', true)
            ->assertSet('incompleteEmployeeNos', [$incomplete->employee_no])
            ->assertSee('This attendance is incomplete. First edit this attendance time.')
            ->assertSee('If you do not edit it, approve the date?')
            ->assertSee($incomplete->employee_no)
            ->assertSee('Yes')
            ->assertSee('No')
            ->assertSet('notice', '');

        $this->assertNull($otCard->fresh()->ot_approved_minutes);
    }

    public function test_complete_date_no_on_incomplete_modal_does_not_approve(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $incomplete = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->punch($incomplete, '2026-12-01 08:00:00');
        app(TimecardService::class)->compute($incomplete, '2026-12-01');

        $withOt = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->work($withOt, ['2026-12-01' => ['08:00', '19:00']]);
        $otCard = Timecard::query()
            ->where('employment_id', $withOt->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->call('completeDate')
            ->assertSet('showIncompleteModal', true)
            ->call('cancelCompleteDate')
            ->assertSet('showIncompleteModal', false)
            ->assertSet('notice', '');

        $this->assertNull($otCard->fresh()->ot_approved_minutes);
    }

    public function test_complete_date_yes_on_incomplete_modal_approves_the_date(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $incomplete = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->punch($incomplete, '2026-12-01 08:00:00');
        app(TimecardService::class)->compute($incomplete, '2026-12-01');

        $withOt = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->work($withOt, ['2026-12-01' => ['08:00', '19:00']]);
        $otCard = Timecard::query()
            ->where('employment_id', $withOt->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->call('completeDate')
            ->assertSet('showIncompleteModal', true)
            ->call('confirmCompleteDate')
            ->assertSet('showIncompleteModal', false)
            ->assertSet('error', '')
            ->assertSet('notice', fn (string $message): bool => str_contains($message, 'OT approved'));

        $this->assertSame(
            (int) $otCard->ot_morning_minutes + (int) $otCard->ot_evening_minutes,
            (int) $otCard->fresh()->ot_approved_minutes,
        );
    }

    public function test_approval_date_with_incomplete_selected_rows_asks_then_approves_complete_rows(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $incomplete = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::EVENING,
            'late_deduction' => true,
        ]);
        $this->punch($incomplete, '2026-12-01 08:00:00');
        app(TimecardService::class)->compute($incomplete, '2026-12-01');

        $complete = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::EVENING,
            'late_deduction' => true,
        ]);
        $this->work($complete, ['2026-12-01' => ['08:36', '19:00']]);
        $completeCard = Timecard::query()
            ->where('employment_id', $complete->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->set('selected', [
                $incomplete->id.'|2026-12-01',
                $complete->id.'|2026-12-01',
            ])
            ->call('completeDate')
            ->assertSet('showIncompleteModal', true)
            ->assertSet('incompleteEmployeeNos', [$incomplete->employee_no])
            ->call('confirmCompleteDate')
            ->assertSet('error', '')
            ->assertSet('notice', fn (string $message): bool => str_contains($message, 'OT approved'));

        $this->assertSame(
            (int) $completeCard->ot_morning_minutes + (int) $completeCard->ot_evening_minutes,
            (int) $completeCard->fresh()->ot_approved_minutes,
        );
    }

    public function test_complete_date_approves_undecided_ot_for_that_day_only(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->work($employment, [
            '2026-12-01' => ['08:00', '19:00'],
            '2026-12-02' => ['08:00', '19:00'],
        ]);

        $dayOne = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();
        $dayTwo = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '2026-12-02')
            ->firstOrFail();
        $this->assertGreaterThan(0, (int) $dayOne->ot_evening_minutes);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->call('completeDate')
            ->assertSet('error', '')
            ->assertSet('notice', fn (string $message): bool => str_contains($message, 'OT approved'));

        $this->assertSame(
            (int) $dayOne->ot_morning_minutes + (int) $dayOne->ot_evening_minutes,
            (int) $dayOne->fresh()->ot_approved_minutes,
        );
        $this->assertNull($dayTwo->fresh()->ot_approved_minutes);
    }

    public function test_complete_date_blocked_for_date_range(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->work($employment, [
            '2026-12-01' => ['08:00', '19:00'],
            '2026-12-02' => ['08:00', '19:00'],
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-02')
            ->call('applyFilters')
            ->call('completeDate')
            ->assertSet('error', 'Select a single date to complete.');

        $this->assertSame(
            2,
            Timecard::query()
                ->where('employment_id', $employment->id)
                ->whereNull('ot_approved_minutes')
                ->count(),
        );
    }

    public function test_complete_date_needs_ot_approve(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING]);
        $this->work($employment, ['2026-12-01' => ['08:00', '19:00']]);

        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->call('completeDate')
            ->assertForbidden();

        $this->assertNull(
            Timecard::query()
                ->where('employment_id', $employment->id)
                ->whereDate('work_date', '2026-12-01')
                ->value('ot_approved_minutes'),
        );
    }

    public function test_board_shows_select_all_checkbox_and_approval_date_button(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $this->work($employment, ['2026-12-01' => ['08:00', '17:00']]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->assertSee('Approval date')
            ->assertDontSee('Complete date')
            ->assertSeeHtml('aria-label="Select all"')
            ->assertSeeHtml('wire:model.live="selected"');
    }

    public function test_select_all_selects_visible_board_rows(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $first = $this->profiled('2026-01-01', $company);
        $second = $this->profiled('2026-01-01', $company);
        $this->work($first, ['2026-12-01' => ['08:00', '17:00']]);
        $this->work($second, ['2026-12-01' => ['08:00', '17:00']]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $component = Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->call('toggleAll');

        $selected = $component->get('selected');
        $this->assertContains($first->id.'|2026-12-01', $selected);
        $this->assertContains($second->id.'|2026-12-01', $selected);
    }

    public function test_approval_date_with_selection_approves_late_and_ot_on_selected_rows_only(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $selected = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::EVENING,
            'late_deduction' => true,
        ]);
        $other = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::EVENING,
            'late_deduction' => true,
        ]);
        $this->work($selected, ['2026-12-01' => ['08:36', '19:00']]);
        $this->work($other, ['2026-12-01' => ['08:36', '19:00']]);

        $selectedCard = Timecard::query()
            ->where('employment_id', $selected->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();
        $otherCard = Timecard::query()
            ->where('employment_id', $other->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();

        $this->assertGreaterThan(0, (int) $selectedCard->late_in_minutes + (int) $selectedCard->early_out_minutes);
        $this->assertGreaterThan(0, (int) $selectedCard->ot_evening_minutes);
        $this->assertFalse((bool) $selectedCard->late_waived);
        $this->assertNull($selectedCard->ot_approved_minutes);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->set('selected', [$selected->id.'|2026-12-01'])
            ->call('completeDate')
            ->assertSet('error', '')
            ->assertSet('notice', fn (string $message): bool => str_contains($message, 'OT approved')
                && str_contains($message, 'Late approved'));

        $selectedCard = $selectedCard->fresh();
        $otherCard = $otherCard->fresh();

        $this->assertSame(
            (int) $selectedCard->ot_morning_minutes + (int) $selectedCard->ot_evening_minutes,
            (int) $selectedCard->ot_approved_minutes,
        );
        $this->assertFalse((bool) $selectedCard->late_waived);
        $this->assertSame(
            (int) $selectedCard->late_in_minutes + (int) $selectedCard->early_out_minutes,
            (int) $selectedCard->late_approved_minutes,
        );
        $this->assertNull($otherCard->ot_approved_minutes);
        $this->assertFalse((bool) $otherCard->late_waived);
        $this->assertNull($otherCard->late_approved_minutes);
    }

    public function test_pending_late_and_ot_row_uses_pending_color(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::EVENING,
            'late_deduction' => true,
        ]);
        $this->work($employment, ['2026-12-01' => ['08:36', '19:00']]);

        $card = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();
        $this->assertGreaterThan(0, (int) $card->late_in_minutes + (int) $card->early_out_minutes);
        $this->assertGreaterThan(0, (int) $card->ot_evening_minutes);
        $this->assertNull($card->late_approved_minutes);
        $this->assertNull($card->ot_approved_minutes);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSeeHtml('bg-orange-50')
            ->assertDontSeeHtml('bg-emerald-50');
    }

    public function test_approved_row_matches_saved_late_and_ot_and_uses_approved_color(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::EVENING,
            'late_deduction' => true,
        ]);
        $this->work($employment, ['2026-12-01' => ['08:36', '19:00']]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->set('selected', [$employment->id.'|2026-12-01'])
            ->call('completeDate')
            ->assertSet('error', '');

        $card = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();
        $late = (int) $card->late_in_minutes + (int) $card->early_out_minutes;
        $ot = (int) $card->ot_morning_minutes + (int) $card->ot_evening_minutes;
        $this->assertSame($late, (int) $card->late_approved_minutes);
        $this->assertSame($ot, (int) $card->ot_approved_minutes);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->assertSeeHtml('bg-emerald-50')
            ->assertDontSeeHtml('bg-orange-50')
            ->assertSeeHtml('>'.(string) (int) $card->late_in_minutes.'</td>')
            ->assertSeeHtml('>'.OtHours::display((int) $card->ot_evening_minutes).'</td>');
    }

    public function test_approval_date_can_reapprove_saved_late_and_ot(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::EVENING,
            'late_deduction' => true,
        ]);
        $this->work($employment, ['2026-12-01' => ['08:36', '19:00']]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->set('selected', [$employment->id.'|2026-12-01'])
            ->call('completeDate')
            ->assertSet('error', '');

        $card = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '2026-12-01')
            ->firstOrFail();
        $firstOtDecidedAt = (string) $card->ot_decided_at;
        $firstLateDecidedAt = (string) $card->late_decided_at;

        Carbon::setTestNow('2026-12-10 09:05:00');

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-01')
            ->call('applyFilters')
            ->set('selected', [$employment->id.'|2026-12-01'])
            ->call('completeDate')
            ->assertSet('error', '')
            ->assertSet('notice', fn (string $message): bool => str_contains($message, 'OT approved')
                && str_contains($message, 'Late approved'));

        $fresh = $card->fresh();
        $this->assertSame(
            (int) $fresh->ot_morning_minutes + (int) $fresh->ot_evening_minutes,
            (int) $fresh->ot_approved_minutes,
        );
        $this->assertSame(
            (int) $fresh->late_in_minutes + (int) $fresh->early_out_minutes,
            (int) $fresh->late_approved_minutes,
        );
        $this->assertNotSame($firstOtDecidedAt, (string) $fresh->ot_decided_at);
        $this->assertNotSame($firstLateDecidedAt, (string) $fresh->late_decided_at);
    }

    public function test_medical_maternity_and_company_leave_count_as_present_on_board_and_reports(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(LeaveSeeder::class);
        $company = $this->company();
        $medEmp = $this->profiled('2026-01-01', $company);
        $matEmp = $this->profiled('2026-01-01', $company);
        $compEmp = $this->profiled('2026-01-01', $company);
        $doEmp = $this->profiled('2026-01-01', $company);
        $user = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $med = LeaveType::query()->where('code', 'MED')->firstOrFail();
        $mat = LeaveType::query()->where('code', 'MAT')->firstOrFail();
        $comp = LeaveType::query()->where('code', 'COMP')->firstOrFail();
        $dayOff = LeaveType::query()->where('code', 'DO')->firstOrFail();

        $svc = app(LeaveService::class);
        $svc->request($medEmp, $med->id, '2026-12-10', LeavePortion::FULL, $user);
        $svc->request($matEmp, $mat->id, '2026-12-10', LeavePortion::FULL, $user);
        $svc->request($compEmp, $comp->id, '2026-12-10', LeavePortion::FULL, $user);
        $svc->request($doEmp, $dayOff->id, '2026-12-10', LeavePortion::FULL, $user);

        Livewire::test(DailyBoard::class)
            ->set('from', '2026-12-10')->set('to', '2026-12-10')
            ->call('applyFilters')
            ->assertSee('Medical leave')
            ->assertDontSee('Present · Medical leave')
            ->assertSee('Maternity leave')
            ->assertSee('Company leave')
            ->assertSee('Day off');

        $reports = app(DailyAttendanceReportService::class);
        $present = $reports->buildPresent('2026-12-10');
        $absent = $reports->build('2026-12-10');

        $this->assertSame(3, $present['totals']['present_count']);
        $presentStatuses = collect($present['groups'])->flatMap(fn ($g) => $g['employees'])->pluck('status')->all();
        $this->assertContains('Medical leave', $presentStatuses);
        $this->assertContains('Maternity leave', $presentStatuses);
        $this->assertContains('Company leave', $presentStatuses);

        $this->assertSame(4, $absent['totals']['absent_count']);
        $absentLeaves = collect($absent['groups'])->flatMap(fn ($g) => $g['employees'])->pluck('absent_leave')->all();
        $this->assertContains('Medical leave', $absentLeaves);
        $this->assertContains('Maternity leave', $absentLeaves);
        $this->assertContains('Company leave', $absentLeaves);
        $this->assertContains('Day off', $absentLeaves);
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
