<?php

namespace Modules\Leave\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Models\Punch;
use Modules\CoreHr\Livewire\EmployeeProfile;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Livewire\LeaveRequests;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveApproverService;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Modules\Workflow\Services\ApprovalService;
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

    public function test_new_leave_for_a_range_creates_one_request_per_ticked_date(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->makeSectionApprover($employment);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->assertSet('approvedByEmploymentId', (string) $approver->id)
            ->set('dateRows', [
                ['date' => '2026-12-01', 'dayType' => 'FULL', 'period' => 'MORNING', 'coveringEmploymentId' => ''],
                ['date' => '2026-12-02', 'dayType' => 'FULL', 'period' => 'MORNING', 'coveringEmploymentId' => ''],
                ['date' => '2026-12-03', 'dayType' => 'FULL', 'period' => 'MORNING', 'coveringEmploymentId' => ''],
            ])
            ->call('removeDateRow', 1)
            ->call('save');

        $this->assertSame(2, LeaveRequest::query()->count());
        $this->assertDatabaseMissing('leave_requests', ['date' => '2026-12-02']);
        $this->assertDatabaseHas('leave_requests', [
            'employment_id' => $employment->id,
            'approved_by_employment_id' => $approver->id,
        ]);
    }

    public function test_dialog_shows_the_balance_and_the_service_error(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->makeSectionApprover($employment);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->loginAs('hr-manager', $employment->company);

        $rows = [];
        for ($day = 1; $day <= 9; $day++) {
            $rows[] = [
                'date' => sprintf('2026-12-%02d', $day),
                'dayType' => 'FULL',
                'period' => 'MORNING',
                'coveringEmploymentId' => '',
            ];
        }

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateRows', $rows)
            ->call('save')
            ->assertSee('8');

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_pre_approved_checkbox_needs_leave_manage(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-officer', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->assertDontSee('Pre-approved');

        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->assertSee('Pre-approved');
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
            ->call('save')
            ->assertHasErrors(['employmentId', 'leaveTypeId', 'approvedByEmploymentId', 'dateRows.0.date']);
    }

    public function test_full_day_shows_full_day_period_and_half_day_shows_morning_evening(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->makeSectionApprover($employment);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => true]);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('leaveTypeId', (string) $type->id)
            ->assertSeeHtml('value="Full day"')
            ->assertDontSeeHtml('>Morning</option>')
            ->set('dateRows.0.dayType', 'HALF')
            ->assertDontSeeHtml('value="Full day"')
            ->assertSeeHtml('>Morning</option>')
            ->assertSeeHtml('>Evening</option>');
    }

    public function test_leave_mode_morning_creates_morning_portion(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->makeSectionApprover($employment);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => true]);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateRows', [[
                'date' => '2026-12-01',
                'dayType' => 'HALF',
                'period' => 'MORNING',
                'coveringEmploymentId' => '',
            ]])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Half day morning');

        $this->assertDatabaseHas('leave_requests', [
            'employment_id' => $employment->id,
            'date' => '2026-12-01',
            'portion' => 'MORNING',
            'approved_by_employment_id' => $approver->id,
        ]);
    }

    public function test_leave_mode_evening_creates_evening_portion(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->makeSectionApprover($employment);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => true]);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateRows', [[
                'date' => '2026-12-01',
                'dayType' => 'HALF',
                'period' => 'EVENING',
                'coveringEmploymentId' => '',
            ]])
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
        $this->makeSectionApprover($employment);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $type->update(['allows_half_day' => false]);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateRows', [[
                'date' => '2026-12-01',
                'dayType' => 'HALF',
                'period' => 'MORNING',
                'coveringEmploymentId' => '',
            ]])
            ->call('save')
            ->assertHasErrors(['dateRows.0.dayType']);

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_section_and_approved_by_fill_when_employee_is_chosen(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->makeSectionApprover($employment);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->assertSet('approvedByEmploymentId', (string) $approver->id)
            ->assertSet('sectionName', 'Approver Section')
            ->assertSet('approvedByName', trim($approver->employee_no.' · '.($approver->person?->name_with_initials ?? '')));
    }

    public function test_department_employee_fills_approved_by_from_child_section_mapping(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->hired('2026-01-01', $employment->company);
        $department = OrgUnit::factory()->create([
            'company_id' => $employment->company_id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'Information Technology',
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $employment->company_id,
            'type' => OrgUnitType::SECTION,
            'parent_id' => $department->id,
            'name' => 'IT',
        ]);
        $employment->currentAssignment()?->update(['org_unit_id' => $department->id]);
        $hr = User::factory()->forCompanies([$employment->company])->withRole('hr-manager')->create(['must_change_password' => false]);
        app(LeaveApproverService::class)->create([
            'company_id' => $employment->company_id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $approver->id,
            'effective_from' => '2026-01-01',
        ], $hr);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->assertSet('sectionName', 'Information Technology')
            ->assertSet('approvedByEmploymentId', (string) $approver->id)
            ->assertSet('approvedByName', trim($approver->employee_no.' · '.($approver->person?->name_with_initials ?? '')));
    }

    public function test_covering_person_shows_active_employee_list(): void
    {
        $employment = $this->profiled('2026-01-01');
        $cover = $this->hired('2026-01-01', $employment->company);
        $this->makeSectionApprover($employment);
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->assertSeeHtml('aria-label="Covering person"')
            ->assertSeeHtml('role="combobox"')
            ->assertSee($cover->employee_no);
    }

    public function test_covering_person_is_saved_on_each_date_row(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->makeSectionApprover($employment);
        $cover = $this->hired('2026-01-01', $employment->company);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->set('leaveTypeId', (string) $type->id)
            ->set('dateRows', [[
                'date' => '2026-12-01',
                'dayType' => 'FULL',
                'period' => 'MORNING',
                'coveringEmploymentId' => (string) $cover->id,
            ]])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('leave_requests', [
            'employment_id' => $employment->id,
            'date' => '2026-12-01',
            'covering_employment_id' => $cover->id,
            'approved_by_employment_id' => $approver->id,
        ]);
    }

    public function test_setting_employee_without_approver_still_works(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->set('employmentId', (string) $employment->id)
            ->assertSet('employmentId', (string) $employment->id)
            ->assertSet('approvedByEmploymentId', '');
    }

    public function test_open_form_defaults_leave_type_to_monthly_leave(): void
    {
        $employment = $this->profiled('2026-01-01');
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->call('openForm')
            ->assertSet('leaveTypeId', (string) $type->id)
            ->assertSeeHtml('aria-label="Add date"')
            ->assertDontSeeHtml('>Add date</button>');
    }

    public function test_table_shows_hod_and_hr_approval_columns_and_buttons(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->makeSectionApprover($employment);
        $approverUser = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('line-manager')
            ->create([
                'person_id' => $approver->person_id,
                'must_change_password' => false,
            ]);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);

        $leave = app(LeaveService::class)->request(
            $employment,
            (int) $type->id,
            '2026-12-01',
            LeavePortion::FULL,
            $officer,
            ['approved_by_employment_id' => $approver->id],
        );

        $this->actingAs($officer);
        CompanyContext::set($employment->company_id);
        Livewire::test(LeaveRequests::class)
            ->assertSeeHtml('aria-label="Edit leave"');

        $this->actingAs($approverUser);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->assertSee('HOD approved')
            ->assertSee('HR approved')
            ->assertSee('Actions')
            ->assertSeeHtml('aria-label="Approve HOD"')
            ->call('approveHod', $leave->id)
            ->assertHasNoErrors();

        $this->assertSame(2, $leave->fresh()->approvalRequest->current_step);
        $this->assertSame('PENDING', $leave->fresh()->status->value);

        $hr = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);
        $this->actingAs($hr);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->assertSeeHtml('aria-label="Approve HR"')
            ->assertDontSeeHtml('aria-label="Edit leave"')
            ->call('approveHr', $leave->id)
            ->assertHasNoErrors();

        $this->assertSame('APPROVED', $leave->fresh()->status->value);
    }

    public function test_edit_is_blocked_after_hod_approval(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->makeSectionApprover($employment);
        $approverUser = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('line-manager')
            ->create([
                'person_id' => $approver->person_id,
                'must_change_password' => false,
            ]);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $officer = $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        $leave = app(LeaveService::class)->request(
            $employment,
            (int) $type->id,
            '2026-12-01',
            LeavePortion::FULL,
            $officer,
            ['approved_by_employment_id' => $approver->id],
        );

        app(ApprovalService::class)->approve($leave->fresh()->approvalRequest, $approverUser);

        Livewire::test(LeaveRequests::class)
            ->call('edit', $leave->id)
            ->assertSet('showForm', false)
            ->assertSet('error', 'This leave can only be edited before HOD approval.');
    }

    public function test_edit_pending_before_hod_updates_the_date(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->makeSectionApprover($employment);
        User::factory()
            ->forCompanies([$employment->company])
            ->withRole('line-manager')
            ->create([
                'person_id' => $approver->person_id,
                'must_change_password' => false,
            ]);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $officer = $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        $leave = app(LeaveService::class)->request(
            $employment,
            (int) $type->id,
            '2026-12-01',
            LeavePortion::FULL,
            $officer,
            ['approved_by_employment_id' => $approver->id],
        );

        Livewire::test(LeaveRequests::class)
            ->call('edit', $leave->id)
            ->assertSet('showForm', true)
            ->assertSet('editingRequestId', $leave->id)
            ->assertSee('Edit leave')
            ->set('dateRows.0.date', '2026-12-05')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $this->assertDatabaseHas('leave_requests', [
            'id' => $leave->id,
            'date' => '2026-12-05',
            'status' => 'PENDING',
        ]);
        $this->assertSame(1, $leave->fresh()->approvalRequest->current_step);
    }

    public function test_approve_all_waiting_hod_and_hr(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->makeSectionApprover($employment);
        $approverUser = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('line-manager')
            ->create([
                'person_id' => $approver->person_id,
                'must_change_password' => false,
            ]);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);

        $first = app(LeaveService::class)->request(
            $employment,
            (int) $type->id,
            '2026-12-01',
            LeavePortion::FULL,
            $officer,
            ['approved_by_employment_id' => $approver->id],
        );
        $second = app(LeaveService::class)->request(
            $employment,
            (int) $type->id,
            '2026-12-02',
            LeavePortion::FULL,
            $officer,
            ['approved_by_employment_id' => $approver->id],
        );

        $this->actingAs($approverUser);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->set('filterDateFrom', '2026-12-01')
            ->set('filterDateTo', '2026-12-02')
            ->assertSee('Approve all waiting HOD')
            ->call('approveAllHod')
            ->assertSet('notice', 'Approved 2 waiting HOD, skipped 0.');

        $this->assertSame(2, $first->fresh()->approvalRequest->current_step);
        $this->assertSame(2, $second->fresh()->approvalRequest->current_step);

        $hr = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);
        $this->actingAs($hr);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveRequests::class)
            ->set('filterDateFrom', '2026-12-01')
            ->set('filterDateTo', '2026-12-02')
            ->call('approveAllHr')
            ->assertSet('notice', 'Approved 2 waiting HR, skipped 0.');

        $this->assertSame('APPROVED', $first->fresh()->status->value);
        $this->assertSame('APPROVED', $second->fresh()->status->value);
    }

    public function test_filters_by_date_employee_and_section(): void
    {
        $employment = $this->profiled('2026-01-01');
        $other = $this->profiled('2026-01-01', $employment->company);
        $approver = $this->makeSectionApprover($employment);
        $otherSection = OrgUnit::factory()->create([
            'company_id' => $employment->company_id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Other Section',
        ]);
        $other->currentAssignment()?->update(['org_unit_id' => $otherSection->id]);

        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $officer = $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        app(LeaveService::class)->request(
            $employment,
            (int) $type->id,
            '2026-12-01',
            LeavePortion::FULL,
            $officer,
            ['approved_by_employment_id' => $approver->id],
        );
        app(LeaveService::class)->request(
            $other,
            (int) $type->id,
            '2026-12-15',
            LeavePortion::FULL,
            $officer,
            ['approved_by_employment_id' => $approver->id],
        );

        $sectionId = (string) $employment->currentAssignment()?->org_unit_id;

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
            ->set('filterOrgUnitId', $sectionId)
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
        $leave = app(LeaveService::class)->request(
            $employment,
            $type->id,
            '2026-12-01',
            LeavePortion::FULL,
            $user,
            ['pre_approved' => true],
        );
        Punch::factory()->create([
            'employment_id' => $employment->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => '2026-12-01 08:00:00',
        ]);

        Livewire::test(LeaveRequests::class)
            ->assertSee('No leave requests.');

        $this->assertSame(LeaveStatus::CANCELLED, $leave->fresh()->status);
    }

    private function makeSectionApprover(Employment $employment): Employment
    {
        $approver = $this->hired('2026-01-01', $employment->company);
        $section = OrgUnit::factory()->create([
            'company_id' => $employment->company_id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Approver Section',
        ]);
        $employment->currentAssignment()?->update(['org_unit_id' => $section->id]);
        $hr = User::factory()->forCompanies([$employment->company])->withRole('hr-manager')->create(['must_change_password' => false]);
        app(LeaveApproverService::class)->create([
            'company_id' => $employment->company_id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $approver->id,
            'effective_from' => '2026-01-01',
        ], $hr);

        return $approver->fresh(['person']);
    }
}
