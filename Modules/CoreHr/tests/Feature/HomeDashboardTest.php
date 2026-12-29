<?php

namespace Modules\CoreHr\Tests\Feature;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Livewire\DailyBoard;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Livewire\HomeDashboard;
use Modules\CoreHr\Services\EmploymentService;
use Modules\CoreHr\Services\HomeDashboardService;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Spatie\Permission\Models\Permission;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class HomeDashboardTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('employee.view');
        Permission::findOrCreate('timecard.view');
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00', config('app.timezone')));
    }

    public function test_active_employee_is_counted_in_total(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        $metrics = app(HomeDashboardService::class)->summary(true);

        $this->assertSame(1, $metrics['total_employees']['count']);
        $this->assertArrayHasKey('department', $metrics['total_employees']['people'][0]);
    }

    public function test_approved_leave_today_increments_today_leave(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        LeaveRequest::factory()->create([
            'company_id' => $c->id,
            'employment_id' => $e->id,
            'leave_type_id' => LeaveType::factory()->create()->id,
            'date' => '2026-11-15',
            'portion' => LeavePortion::FULL,
            'days' => 1.0,
            'status' => LeaveStatus::APPROVED,
            'requested_by' => $user->id,
        ]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        $metrics = app(HomeDashboardService::class)->summary(true);

        $this->assertSame(1, $metrics['today_leave']['count']);
        $this->assertSame($e->employee_no, $metrics['today_leave']['people'][0]['employee_no']);
    }

    public function test_today_attendance_matches_the_daily_board_count(): void
    {
        $c = $this->company();
        $in = $this->profiled('2026-01-01', $c);
        $full = $this->profiled('2026-01-01', $c);
        $credited = $this->profiled('2026-01-01', $c);
        $this->profiled('2026-01-01', $c);
        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        foreach ([[$in, '08:00:00'], [$full, '07:55:00'], [$full, '09:30:00']] as [$e, $time]) {
            Punch::factory()->create([
                'employment_id' => $e->id,
                'resolution' => PunchResolution::RESOLVED,
                'punched_at' => '2026-11-15 '.$time,
            ]);
        }

        LeaveRequest::factory()->create([
            'company_id' => $c->id,
            'employment_id' => $credited->id,
            'leave_type_id' => LeaveType::factory()->create(['counts_as_credited' => true, 'deducts_balance' => false])->id,
            'date' => '2026-11-15',
            'portion' => LeavePortion::FULL,
            'days' => 1.0,
            'status' => LeaveStatus::APPROVED,
            'requested_by' => $user->id,
        ]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        $metrics = app(HomeDashboardService::class)->summary(true);
        $board = Livewire::test(DailyBoard::class)->viewData('cards');

        $this->assertSame(3, $metrics['today_present']['count']);
        $this->assertSame($board['Today attendance'], $metrics['today_present']['count']);
        $this->assertSame(1, $metrics['today_absent']['count']);
    }

    public function test_birthdays_today_and_tomorrow_are_listed(): void
    {
        $c = $this->company();
        $todayPerson = $this->person(['name_with_initials' => 'T. Today']);
        $tomorrowPerson = $this->person(['name_with_initials' => 'T. Tomorrow']);
        $todayPerson->forceFill(['date_of_birth' => '1990-11-15'])->save();
        $tomorrowPerson->forceFill(['date_of_birth' => '1991-11-16'])->save();
        $this->hired('2026-01-01', $c, [], $todayPerson->fresh());
        $this->hired('2026-01-01', $c, [], $tomorrowPerson->fresh());

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        $metrics = app(HomeDashboardService::class)->summary(false);

        $this->assertSame(1, $metrics['today_birthdays']['count']);
        $this->assertSame('T. Today', $metrics['today_birthdays']['people'][0]['name']);
        $this->assertSame(1, $metrics['tomorrow_birthdays']['count']);
        $this->assertSame('T. Tomorrow', $metrics['tomorrow_birthdays']['people'][0]['name']);
    }

    public function test_three_month_hire_milestone_is_listed(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-08-15', $c, [], $this->person(['name_with_initials' => 'T. Three']));

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        $metrics = app(HomeDashboardService::class)->summary(false);

        $this->assertSame(1, $metrics['three_month']['count']);
        $this->assertSame($e->employee_no, $metrics['three_month']['people'][0]['employee_no']);
    }

    public function test_six_month_confirmation_due_is_listed(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c, [], $this->person(['name_with_initials' => 'T. Six']));
        $e->update(['confirmation_due_date' => '2026-11-20']);

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        $metrics = app(HomeDashboardService::class)->summary(false);

        $this->assertSame(1, $metrics['six_month']['count']);
        $this->assertSame($e->employee_no, $metrics['six_month']['people'][0]['employee_no']);
    }

    public function test_component_needs_employee_view(): void
    {
        $c = $this->company();
        $user = User::factory()->forCompanies([$c])->create(['must_change_password' => false]);

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->assertForbidden();
    }

    public function test_home_page_shows_dashboard_for_allowed_user(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Total Employee')
            ->assertSee('Today Birthday')
            ->assertSee('3 Months Completed (This Month)')
            ->assertSee('Total Employees — Department Wise')
            ->assertDontSee('Good morning')
            ->assertDontSee('Welcome to the dashboard.')
            ->assertSee($user->name)
            ->assertDontSee('Attendance Bar Chart');
    }

    public function test_attendance_kpis_are_blank_without_timecard_view(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->assertSee('Total Employee')
            ->assertSee('—');
    }

    public function test_late_timecard_increments_today_late(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        $period = app(PayPeriodService::class)->ensure($c, 2026, 11);

        Timecard::factory()->create([
            'company_id' => $c->id,
            'employment_id' => $e->id,
            'pay_period_id' => $period->id,
            'work_date' => '2026-11-15',
            'late_in_minutes' => 15,
            'early_out_minutes' => 0,
            'punch_count' => 2,
        ]);

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        $metrics = app(HomeDashboardService::class)->summary(true);

        $this->assertSame(1, $metrics['today_late']['count']);
    }

    public function test_total_employees_card_shows_department_chart_only(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c, [], $this->person(['name_with_initials' => 'T. Modal']));

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->assertSee('Total Employees — Department Wise')
            ->assertDontSee('Attendance Bar Chart')
            ->call('openDetails', 'total_employees')
            ->assertSet('showDetails', false)
            ->assertSet('detailKey', 'total_employees')
            ->assertSee('Total Employees — Department Wise')
            ->assertDontSee('Emp no.');
    }

    public function test_absent_card_shows_subsection_chart_and_count_table(): void
    {
        $c = $this->company();
        $dept = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'Production',
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SECTION,
            'parent_id' => $dept->id,
            'name' => 'Line A',
        ]);
        $subsection = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SUBSECTION,
            'parent_id' => $section->id,
            'name' => 'Cell 1',
        ]);
        OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SUBSECTION,
            'parent_id' => $section->id,
            'name' => 'Cell 2',
        ]);

        $employment = app(EmploymentService::class)->hire(
            $this->person([
                'name_with_initials' => 'A. Absent',
                'calling_name' => 'Absent Caller',
            ]),
            $c,
            $this->emp(['hire_date' => '2026-01-01']),
            $this->asg($c, ['org_unit_id' => $subsection->id]),
        );

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->call('openDetails', 'today_absent')
            ->assertSet('showDetails', true)
            ->assertSet('detailKey', 'today_absent')
            ->assertSee('Today Absent — All Subsections')
            ->assertSee('Cell 1')
            ->assertSee('Cell 2')
            ->assertSee('Production')
            ->assertSee('Line A')
            ->assertSee('Present')
            ->assertSee('Absent')
            ->assertSee('Absent %')
            ->call('openAbsentPeople', 'Production', 'Line A', 'Cell 1')
            ->assertSet('showAbsentModal', true)
            ->assertSee('Absent — Cell 1')
            ->assertSee('Calling name')
            ->assertSee('Absent Caller')
            ->assertSee($employment->employee_no);
    }

    public function test_clicking_a_card_opens_details_modal_with_name_emp_no_department(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-08-15', $c, [], $this->person(['name_with_initials' => 'T. Modal']));

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->call('openDetails', 'three_month')
            ->assertSet('showDetails', true)
            ->assertSet('detailTitle', '3 months completed')
            ->assertSee('T. Modal')
            ->assertSee($e->employee_no)
            ->assertSee('Emp no.')
            ->assertSee('Department');
    }

    public function test_modal_can_download_excel_and_pdf(): void
    {
        ini_set('memory_limit', '512M');

        $c = $this->company();
        $this->hired('2026-08-15', $c, [], $this->person(['name_with_initials' => 'T. Export']));

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view', 'timecard.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->call('openDetails', 'three_month')
            ->call('downloadExcel')
            ->assertFileDownloaded('home-3-months-completed.xlsx');

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->call('openDetails', 'three_month')
            ->call('downloadPdf')
            ->assertFileDownloaded('home-3-months-completed.pdf');
    }

    public function test_today_birthday_wish_image_can_be_downloaded(): void
    {
        $c = $this->company();
        $person = $this->person(['name_with_initials' => 'B. Day']);
        $person->forceFill(['date_of_birth' => '1990-11-15'])->save();
        $employment = $this->hired('2026-01-01', $c, [], $person->fresh());

        $user = User::factory()
            ->forCompanies([$c])
            ->withPermissions('employee.view')
            ->create(['must_change_password' => false]);

        $this->actingAs($user);
        CompanyContext::set($c->id);

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->call('openDetails', 'today_birthdays')
            ->assertSee('Download Red blue wish')
            ->assertSee('Download Classic wish')
            ->assertSee('Download Edirisingha wish')
            ->call('downloadBirthdayWish', $employment->id, 'red-blue')
            ->assertFileDownloaded('birthday-wish-red-blue-'.Str::slug((string) $employment->employee_no).'.png');

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->call('openDetails', 'today_birthdays')
            ->call('downloadBirthdayWish', $employment->id, 'classic')
            ->assertFileDownloaded('birthday-wish-classic-'.Str::slug((string) $employment->employee_no).'.png');

        Livewire::actingAs($user)
            ->test(HomeDashboard::class)
            ->call('openDetails', 'today_birthdays')
            ->call('downloadBirthdayWish', $employment->id, 'edirisingha')
            ->assertFileDownloaded('birthday-wish-edirisingha-'.Str::slug((string) $employment->employee_no).'.png');
    }
}
