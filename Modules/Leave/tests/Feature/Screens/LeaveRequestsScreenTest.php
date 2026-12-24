<?php

namespace Modules\Leave\Tests\Feature\Screens;

use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Models\Punch;
use Modules\CoreHr\Livewire\EmployeeProfile;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Livewire\LeaveRequests;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Modules\Workflow\Models\ApprovalRequest;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LeaveRequestsScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(LeaveSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_new_leave_for_a_date_range_creates_one_hr_approved_request_per_date(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->loginAs('hr-officer', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-03')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('notice', 'Leave applied for 1 employee(s).');

        $this->assertSame(
            ['2026-12-01', '2026-12-02', '2026-12-03'],
            LeaveRequest::query()->orderBy('date')->get()->map(fn ($r) => $r->date->toDateString())->all(),
        );
        $this->assertSame(3, LeaveRequest::query()->where('status', LeaveStatus::APPROVED)->count());
        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_dialog_shows_the_service_error(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-09')
            ->call('save')
            ->assertSet('showForm', true)
            ->assertSee($employment->employee_no)
            ->assertSee('Insufficient leave balance. Available: 0.');

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_form_has_no_pre_approved_or_approved_by_fields(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->assertDontSee('Pre-approved')
            ->assertDontSee('Approved by')
            ->assertSee('Employee wise')
            ->assertSee('Department wise');
    }

    public function test_leave_tab_shows_the_ledger_and_balance(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-officer', $employment->company);

        Livewire::test(EmployeeProfile::class, ['employment' => $employment])
            ->set('tab', 'leave')
            ->assertSee('Granted')
            ->assertSee('Balance')
            ->assertSee('Leave mode');
    }

    public function test_requests_screen_uses_time_and_leave_module_layout(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-officer', $employment->company);

        $this->get(route('leave.requests.index'))
            ->assertOk()
            ->assertSee('Leave')
            ->assertSee('Leave requests');
    }

    public function test_save_validates_required_fields(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('leaveTypeId', '')
            ->set('dateFrom', '')
            ->call('save')
            ->assertHasErrors(['employmentId', 'leaveTypeId', 'dateFrom']);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('applyMode', 'department')
            ->call('save')
            ->assertHasErrors(['departmentId', 'selectedEmploymentIds']);
    }

    public function test_date_to_before_date_from_is_refused(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateFrom', '2026-12-05')
            ->set('dateTo', '2026-12-04')
            ->call('save')
            ->assertHasErrors(['dateTo']);

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_full_day_shows_full_day_period_and_half_day_shows_morning_evening(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => true]);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('leaveTypeId', (string) $type->id)
            ->assertSeeHtml('value="Full day"')
            ->assertDontSeeHtml('>Morning</option>')
            ->set('dayType', 'HALF')
            ->assertDontSeeHtml('value="Full day"')
            ->assertSeeHtml('>Morning</option>')
            ->assertSeeHtml('>Evening</option>');
    }

    public function test_half_day_is_only_offered_for_a_single_date(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => true]);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('leaveTypeId', (string) $type->id)
            ->assertSeeHtml('<option value="HALF">H/D</option>')
            ->set('dateTo', '2026-12-03')
            ->assertDontSeeHtml('<option value="HALF">H/D</option>');
    }

    public function test_leave_mode_morning_creates_morning_portion(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => true]);
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->set('filterDateFrom', '2026-12-01')
            ->set('filterDateTo', '2026-12-01')
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-01')
            ->set('dayType', 'HALF')
            ->set('period', 'MORNING')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Half day morning');

        $this->assertDatabaseHas('leave_requests', [
            'employment_id' => $employment->id,
            'date' => '2026-12-01',
            'portion' => 'MORNING',
            'status' => 'APPROVED',
        ]);
    }

    public function test_leave_mode_evening_creates_evening_portion(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => true]);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-01')
            ->set('dayType', 'HALF')
            ->set('period', 'EVENING')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('leave_requests', [
            'employment_id' => $employment->id,
            'date' => '2026-12-01',
            'portion' => 'EVENING',
        ]);
    }

    public function test_half_day_mode_rejected_when_type_disallows_half_day(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => false]);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dayType', 'HALF')
            ->set('period', 'MORNING')
            ->call('save')
            ->assertHasErrors(['dayType']);

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_employee_options_use_the_calling_name(): void
    {
        $employment = $this->profiled('2026-01-01');
        $employment->person->update(['calling_name' => 'Kamal', 'name_with_initials' => 'K. P. Perera']);
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->assertSee($employment->employee_no.' · Kamal');
    }

    public function test_selected_leave_type_shows_its_name_and_rule(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-manager', $employment->company);
        $medical = LeaveType::query()->where('code', 'MED')->firstOrFail();
        $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();
        $dayOff = LeaveType::query()->where('code', 'DO')->firstOrFail();

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('leaveTypeId', (string) $medical->id)
            ->assertSee('Medical leave · Counts as present')
            ->set('leaveTypeId', (string) $annual->id)
            ->assertSee('Annual leave · Uses leave count')
            ->set('leaveTypeId', (string) $dayOff->id)
            ->assertSee('Day off · Counts as absent');
    }

    public function test_covering_person_shows_active_employee_list(): void
    {
        $employment = $this->profiled('2026-01-01');
        $cover = $this->hired('2026-01-01', $employment->company);
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->assertSeeHtml('aria-label="Covering person"')
            ->assertSeeHtml('role="combobox"')
            ->assertSee($cover->employee_no);
    }

    public function test_covering_person_is_saved_on_each_date(): void
    {
        $employment = $this->profiled('2026-01-01');
        $cover = $this->hired('2026-01-01', $employment->company);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-02')
            ->set('coveringEmploymentId', (string) $cover->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2, LeaveRequest::query()->where('covering_employment_id', $cover->id)->count());
    }

    public function test_open_form_defaults_to_the_first_active_leave_type_and_today(): void
    {
        $employment = $this->profiled('2026-01-01');
        $first = LeaveType::query()->where('is_active', true)->orderBy('name')->firstOrFail();
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->assertSet('leaveTypeId', (string) $first->id)
            ->assertSet('dateFrom', '2026-12-01')
            ->assertSet('dateTo', '2026-12-01')
            ->assertSet('applyMode', 'employee');
    }

    public function test_table_has_no_status_checkboxes_or_hod_columns_and_shows_calling_name(): void
    {
        $employment = $this->profiled('2026-01-01');
        $employment->person->update(['calling_name' => 'Nimal']);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $user = $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);
        app(LeaveService::class)->request($employment, (int) $type->id, '2026-12-01', LeavePortion::FULL, $user);

        Livewire::test(LeaveRequests::class)
            ->assertDontSeeHtml('wire:model.live="statuses"')
            ->assertDontSee('HOD approved')
            ->assertDontSee('Approve all')
            ->assertDontSeeHtml('aria-label="Approve HOD"')
            ->assertDontSeeHtml('aria-label="Edit leave"')
            ->assertSee('HR approved')
            ->assertSee('Nimal')
            ->assertSee($type->name)
            ->assertSeeHtml('aria-label="Cancel leave"');
    }

    public function test_cancelled_leave_is_hidden_from_the_list(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $user = $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);
        $leave = app(LeaveService::class)->request($employment, (int) $type->id, '2026-12-01', LeavePortion::FULL, $user);

        Livewire::test(LeaveRequests::class)
            ->assertDontSee('No leave requests.')
            ->call('cancel', $leave->id)
            ->assertSee('No leave requests.');

        $this->assertSame(LeaveStatus::CANCELLED, $leave->fresh()->status);
    }

    public function test_department_mode_lists_its_employees_and_applies_to_the_ticked_ones_only(): void
    {
        $inDepartment = $this->profiled('2026-01-01');
        $company = $inDepartment->company;
        $inSection = $this->profiled('2026-01-01', $company);
        $outside = $this->profiled('2026-01-01', $company);
        $department = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'Information Technology',
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::SECTION,
            'parent_id' => $department->id,
            'name' => 'IT',
        ]);
        $inDepartment->currentAssignment()?->update(['org_unit_id' => $department->id]);
        $inSection->currentAssignment()?->update(['org_unit_id' => $section->id]);
        $type = LeaveType::query()->where('code', 'COMP')->firstOrFail();
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('applyMode', 'department')
            ->set('departmentId', (string) $department->id)
            ->assertSee($inDepartment->employee_no)
            ->assertSee($inSection->employee_no)
            ->call('selectAllDepartmentEmployees')
            ->assertCount('selectedEmploymentIds', 2)
            ->set('selectedEmploymentIds', [(string) $inSection->id])
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-02')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('notice', 'Leave applied for 1 employee(s).');

        $this->assertSame(2, LeaveRequest::query()->where('employment_id', $inSection->id)->count());
        $this->assertSame(0, LeaveRequest::query()->where('employment_id', $inDepartment->id)->count());
        $this->assertSame(0, LeaveRequest::query()->where('employment_id', $outside->id)->count());
    }

    public function test_filters_by_date_employee_and_section(): void
    {
        $employment = $this->profiled('2026-01-01');
        $other = $this->profiled('2026-01-01', $employment->company);
        $section = OrgUnit::factory()->create([
            'company_id' => $employment->company_id,
            'type' => OrgUnitType::SECTION,
            'name' => 'First Section',
        ]);
        $employment->currentAssignment()?->update(['org_unit_id' => $section->id]);
        $otherSection = OrgUnit::factory()->create([
            'company_id' => $employment->company_id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Other Section',
        ]);
        $other->currentAssignment()?->update(['org_unit_id' => $otherSection->id]);

        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $officer = $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        app(LeaveService::class)->request($employment, (int) $type->id, '2026-12-01', LeavePortion::FULL, $officer);
        app(LeaveService::class)->request($other, (int) $type->id, '2026-12-15', LeavePortion::FULL, $officer);

        Livewire::test(LeaveRequests::class)
            ->set('filterDateFrom', '2026-12-01')
            ->set('filterDateTo', '2026-12-10')
            ->assertSee('2026-12-01')
            ->assertDontSee('2026-12-15')
            ->set('filterDateFrom', '')
            ->set('filterDateTo', '')
            ->set('filterEmploymentId', (string) $other->id)
            ->assertSee('2026-12-15')
            ->assertDontSee('2026-12-01')
            ->set('filterEmploymentId', '')
            ->set('filterOrgUnitId', (string) $section->id)
            ->assertSee('2026-12-01')
            ->assertDontSee('2026-12-15');
    }

    public function test_leave_list_cancels_approved_leave_when_employee_has_punched(): void
    {
        $employment = $this->profiled('2026-01-01');
        $employment->person->update(['name_with_initials' => 'A. Attended Leave']);
        $user = $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $leave = app(LeaveService::class)->request($employment, $type->id, '2026-12-01', LeavePortion::FULL, $user);
        Punch::factory()->create([
            'employment_id' => $employment->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => '2026-12-01 08:00:00',
        ]);

        Livewire::test(LeaveRequests::class)
            ->assertSee('No leave requests.');

        $this->assertSame(LeaveStatus::CANCELLED, $leave->fresh()->status);
    }
}
