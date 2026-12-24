<?php

namespace Modules\Workflow\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\AttendanceMode;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Services\AdjustmentService;
use Modules\Attendance\Services\TimeProfileService;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Services\EmploymentRequestService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\AdvanceService;
use Modules\Payroll\Services\CompensationRequestService;
use Modules\Workflow\Enums\ApprovalActionType;
use Modules\Workflow\Enums\ApprovalStatus;
use Modules\Workflow\Livewire\MyApprovals;
use Modules\Workflow\Models\ApprovalRequest;
use Modules\Workflow\Services\ApprovalService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class ApprovalFieldRowsTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
    }

    public function test_two_changed_person_fields_create_two_rows_in_one_group(): void
    {
        $employment = $this->hired();
        $employment->person->update([
            'calling_name' => 'Avishka',
            'first_name' => 'Avishka',
        ]);
        $officer = $this->officer($employment);

        $request = app(EmploymentRequestService::class)->request($officer, 'UPDATE_PERSON', $employment, [
            'person' => [
                'calling_name' => 'Sunil',
                'first_name' => 'Sunil',
            ],
            'reason' => 'Personal details update',
        ]);

        $rows = ApprovalRequest::query()->where('group_id', $request->id)->orderBy('id')->get();

        $this->assertCount(2, $rows);
        $this->assertTrue($rows->every(fn (ApprovalRequest $row) => $row->status === ApprovalStatus::PENDING));
        $this->assertTrue($rows->every(fn (ApprovalRequest $row) => (int) $row->group_id === (int) $request->id));
        $this->assertSame((int) $employment->id, (int) $request->fresh()->employment_id);
        $this->assertEqualsCanonicalizing(
            ['Calling name', 'First name'],
            $rows->pluck('field')->all(),
        );
        $this->assertSame('Personal details update', $request->fresh()->reason);
    }

    public function test_meals_amount_edit_stores_one_row_with_old_new_and_reason(): void
    {
        $this->seed(PayComponentSeeder::class);
        $employment = $this->paid();
        $meals = PayComponent::query()->where('code', 'MEALS')->firstOrFail();
        $row = EmployeeComponent::query()->create([
            'company_id' => $employment->company_id,
            'employment_id' => $employment->id,
            'pay_component_id' => $meals->id,
            'amount' => '3500.00',
            'effective_from' => $employment->hire_date->toDateString(),
            'effective_to' => null,
        ]);
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('approval.act', 'compensation.manage')
            ->create(['must_change_password' => false]);

        $request = app(CompensationRequestService::class)->request(
            $officer,
            'CHANGE_COMPONENT',
            $employment,
            [
                'employee_component_id' => $row->id,
                'amount' => '5000.00',
                'from' => $employment->hire_date->toDateString(),
                'change_reason' => 'Meals change',
            ],
        );

        $rows = ApprovalRequest::query()->where('group_id', $request->id)->orderBy('id')->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Meals', $rows[0]->field);
        $this->assertSame('3500.00', $rows[0]->old_value);
        $this->assertSame('5000.00', $rows[0]->new_value);
        $this->assertSame('Meals change', $rows[0]->reason);
    }

    public function test_approving_either_field_row_applies_once_and_marks_the_group(): void
    {
        $employment = $this->hired();
        $employment->person->update([
            'calling_name' => 'Avishka',
            'first_name' => 'Avishka',
        ]);
        $officer = $this->officer($employment);
        $manager = $this->manager($employment);

        $request = app(EmploymentRequestService::class)->request($officer, 'UPDATE_PERSON', $employment, [
            'person' => [
                'calling_name' => 'Sunil',
                'first_name' => 'Sunil',
            ],
            'reason' => 'Personal details update',
        ]);

        $sibling = ApprovalRequest::query()
            ->where('group_id', $request->id)
            ->where('id', '!=', $request->id)
            ->firstOrFail();

        app(ApprovalService::class)->approve($sibling, $manager);

        $this->assertSame('Sunil', $employment->person->fresh()->calling_name);
        $this->assertSame('Sunil', $employment->person->fresh()->first_name);

        foreach (ApprovalRequest::query()->where('group_id', $request->id)->get() as $row) {
            $this->assertSame(ApprovalStatus::APPROVED, $row->status);
            $this->assertSame((int) $manager->id, (int) $row->approved_by);
        }
    }

    public function test_leave_advance_and_attendance_persist_field_rows_and_keep_the_returned_id(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(LeaveSeeder::class);

        $employment = $this->paid('2026-01-01');
        app(TimeProfileService::class)->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
            'attendance_mode' => AttendanceMode::PUNCH,
            'ot_mode' => OtMode::NONE,
            'late_deduction' => false,
        ]);
        $employment = $employment->fresh();
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('approval.act', 'leave.manage', 'attendance.adjust', 'advance.manage')
            ->create(['must_change_password' => false]);

        $leaveTypeId = (int) LeaveType::query()->where('code', 'ML')->value('id');
        $leave = LeaveRequest::query()->create([
            'company_id' => $employment->company_id,
            'employment_id' => $employment->id,
            'leave_type_id' => $leaveTypeId,
            'date' => '2026-12-11',
            'portion' => LeavePortion::FULL,
            'days' => 1.0,
            'status' => LeaveStatus::PENDING,
            'requested_by' => $officer->id,
        ]);
        $leaveApproval = app(ApprovalService::class)->submit(
            'LEAVE_REQUEST',
            (int) $employment->company_id,
            LeaveRequest::class,
            $leave->id,
            ApprovalActionType::CREATE,
            [
                'leave_type_id' => $leaveTypeId,
                'date' => '2026-12-11',
                'portion' => LeavePortion::FULL->value,
                'days' => 1.0,
            ],
            $officer,
            (int) $employment->id,
        );
        $leave->update(['approval_request_id' => $leaveApproval->id]);

        $this->assertSame($leaveApproval->id, (int) $leave->fresh()->approval_request_id);
        $this->assertGreaterThanOrEqual(1, ApprovalRequest::query()->where('group_id', $leaveApproval->id)->count());
        $this->assertNotNull($leaveApproval->fresh()->field);

        $period = app(PayPeriodService::class)->ensure($employment->company, 2026, 12);
        $advance = app(AdvanceService::class)->request($employment, $period, '10000.00', 'Urgent', $officer);
        $this->assertSame($advance->approval_request_id, (int) $advance->approvalRequest->id);
        $this->assertSame('Amount', $advance->approvalRequest->fresh()->field);
        $this->assertSame('10000.00', $advance->approvalRequest->fresh()->new_value);

        $adjustment = app(AdjustmentService::class)->addPunch(
            $employment,
            '2026-09-01 08:15:00',
            'Forgot to punch in',
            $officer,
        );
        $this->assertSame($adjustment->approval_request_id, (int) $adjustment->approvalRequest->id);
        $this->assertSame('Date and time', $adjustment->approvalRequest->fresh()->field);
        $this->assertSame('Forgot to punch in', $adjustment->approvalRequest->fresh()->reason);

        Carbon::setTestNow();
    }

    public function test_my_approvals_shows_employee_number_name_and_stored_field_values(): void
    {
        $employment = $this->hired();
        $employment->person->update(['calling_name' => 'Avishka']);
        $officer = $this->officer($employment);
        $manager = $this->manager($employment);

        app(EmploymentRequestService::class)->request($officer, 'UPDATE_PERSON', $employment, [
            'person' => ['calling_name' => 'Sunil'],
            'reason' => 'Personal details update',
        ]);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->assertSee($employment->employee_no)
            ->assertSee($employment->person->fresh()->name_with_initials ?? 'Avishka')
            ->assertSee('Calling name')
            ->assertSee('Avishka')
            ->assertSee('Sunil')
            ->assertSee('Reason')
            ->assertSee('Personal details update')
            ->assertSee($officer->name);
    }

    private function officer($employment): User
    {
        return User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('approval.act', 'employee.update')
            ->create(['must_change_password' => false]);
    }

    private function manager($employment): User
    {
        return User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);
    }
}
