<?php

namespace Modules\CoreHr\Tests\Feature\Screens;

use App\Models\User;
use Database\Seeders\ApprovalDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Models\DeviceGroup;
use Modules\Attendance\Models\EmploymentTimeProfile;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Livewire\Tabs\EditEmploymentStep;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\PayRateService;
use Modules\Workflow\Enums\ApprovalStatus;
use Modules\Workflow\Models\ApprovalRequest;
use Modules\Workflow\Services\ApprovalService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class EditEmploymentStepTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ApprovalDefinitionSeeder::class);
    }

    public function test_classification_can_be_updated(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company, ['type' => EmploymentType::PROBATION->value]);
        $category = EmployeeCategory::factory()->create(['name' => 'Factory']);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertSee('Employment')
            ->set('type', EmploymentType::PERMANENT->value)
            ->set('employeeCategoryId', $category->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $employment->refresh();
        $this->assertSame(EmploymentType::PROBATION, $employment->type);
        $this->assertNull($employment->employee_category_id);

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        $employment->refresh();
        $this->assertSame(EmploymentType::PERMANENT, $employment->type);
        $this->assertSame($category->id, $employment->employee_category_id);
    }

    public function test_assignment_change_sends_for_approval_for_hr_manager(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-06-01', $company);
        $hireOrgUnitId = $employment->currentAssignment()->org_unit_id;
        $designation = Designation::factory()->create();
        $orgUnit = OrgUnit::factory()->create(['company_id' => $company->id]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertDontSeeHtml('wire:model="gradeId"')
            ->set('effectiveFrom', '2026-09-01')
            ->set('orgUnitId', $orgUnit->id)
            ->set('designationId', $designation->id)
            ->set('reason', 'Promotion')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $this->assertSame(1, $employment->assignments()->count());
        $this->assertSame($hireOrgUnitId, $employment->assignmentOn('2026-09-01')->org_unit_id);

        $approver = User::factory()
            ->forCompanies([$company])
            ->withRole('super-admin')
            ->create(['must_change_password' => false]);
        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), $approver);

        $assignment = $employment->assignmentOn('2026-09-01');
        $this->assertSame($designation->id, $assignment->designation_id);
        $this->assertSame($orgUnit->id, $assignment->org_unit_id);
    }

    public function test_changing_effective_from_reloads_assignment_fields_for_that_date(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-06-01', $company);
        $hireOrgUnitId = $employment->assignmentOn('2026-06-01')->org_unit_id;
        $laterOrgUnit = OrgUnit::factory()->create(['company_id' => $company->id]);

        app(EmploymentService::class)->changeAssignment(
            $employment,
            '2026-09-01',
            ['org_unit_id' => $laterOrgUnit->id],
            'Move',
        );

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment->fresh()])
            ->set('effectiveFrom', '2026-08-15')
            ->assertSet('orgUnitId', $hireOrgUnitId)
            ->set('effectiveFrom', '2026-09-15')
            ->assertSet('orgUnitId', $laterOrgUnit->id);
    }

    public function test_employee_no_and_hire_date_stay_read_only_labels(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertSee('Employee number and hire date cannot be edited here.')
            ->assertSee('Save each section separately')
            ->assertSeeHtml('wire:click="saveEmploymentSection"')
            ->assertSeeHtml('wire:click="saveTimeProfileSection"')
            ->assertSeeHtml('wire:click="saveEmploymentDetailsSection"')
            ->assertDontSee('use Change assignment')
            ->assertSee($employment->employee_no)
            ->assertSee('2026-01-01')
            ->assertSee('EPF, confirmation, hostel and meals')
            ->assertSee('Fingerprint');
    }

    public function test_date_of_appointment_sends_for_approval_without_changing_hire_date(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertSet('appointmentDate', '2026-01-01')
            ->set('appointmentDate', '2026-02-15')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $employment->refresh();
        $this->assertSame('2026-01-01', $employment->hire_date->toDateString());
        $this->assertSame('2026-01-01', $employment->appointment_date->toDateString());

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        $employment->refresh();
        $this->assertSame('2026-01-01', $employment->hire_date->toDateString());
        $this->assertSame('2026-02-15', $employment->appointment_date->toDateString());
    }

    public function test_employment_details_sends_for_approval(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company, [
            'type' => EmploymentType::PROBATION->value,
            'epf_liable' => true,
            'epf_no' => '100',
        ]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->set('confirmationDueDate', '2026-08-01')
            ->set('hostelAvailable', true)
            ->set('foodBreakfast', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $employment->refresh();
        $this->assertSame('100', $employment->epf_no);
        $this->assertFalse($employment->hostel_available);

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame(ApprovalStatus::PENDING, $request->status);
        $this->assertSame('UPDATE_EMPLOYMENT_DETAILS', $request->payload['operation']);

        app(ApprovalService::class)->approve($request, auth()->user());

        $employment->refresh();
        $this->assertSame('100', $employment->epf_no);
        $this->assertSame('2026-08-01', $employment->confirmation_due_date->toDateString());
        $this->assertTrue($employment->hostel_available);
        $this->assertTrue($employment->food_breakfast);
    }

    public function test_existing_epf_number_is_locked_and_cannot_be_edited(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company, [
            'type' => EmploymentType::PERMANENT->value,
            'epf_liable' => true,
            'epf_no' => '3010',
        ]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertSet('epfNoLocked', true)
            ->assertSet('epfLiable', true)
            ->assertSet('epfNo', '3010')
            ->assertSee('EPF number is locked once issued')
            ->assertDontSeeHtml('wire:model.live="epfNo"')
            ->set('epfNo', '9999')
            ->assertSet('epfNo', '3010')
            ->call('toggleEpfLiable')
            ->assertSet('epfLiable', true)
            ->assertSet('epfNo', '3010');
    }

    public function test_empty_epf_number_can_be_set_when_liable_is_on(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company, [
            'type' => EmploymentType::PERMANENT->value,
            'epf_liable' => false,
            'epf_no' => null,
        ]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertSet('epfNoLocked', false)
            ->call('toggleEpfLiable')
            ->assertSet('epfLiable', true)
            ->set('epfNo', '321')
            ->assertSet('epfNo', '321')
            ->assertSeeHtml('wire:model.live="epfNo"')
            ->call('saveEmploymentDetailsSection')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');
    }

    public function test_existing_fingerprint_is_loaded_in_the_edit_form(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company);
        DeviceGroup::factory()->create(['code' => 'NIT', 'name' => 'Nittambuwa', 'is_active' => true]);
        BiometricEnrolment::factory()->create([
            'employment_id' => $employment->id,
            'device_group' => 'NIT',
            'device_user_id' => 55,
            'valid_from' => '2026-01-01',
            'valid_to' => null,
        ]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertSet('deviceGroup', 'NIT')
            ->assertSet('deviceUserId', 55)
            ->assertSet('enrolFrom', '2026-01-01')
            ->assertSee('Fingerprint');
    }

    public function test_saving_an_edit_does_not_treat_the_employees_own_fingerprint_as_taken(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company);
        DeviceGroup::factory()->create(['code' => 'NIT', 'name' => 'Nittambuwa', 'is_active' => true]);
        BiometricEnrolment::factory()->create([
            'employment_id' => $employment->id,
            'device_group' => 'NIT',
            'device_user_id' => 55,
            'valid_from' => '2026-01-01',
            'valid_to' => null,
        ]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment, 'profileSheet' => true])
            ->set('enrolFrom', '2026-12-01')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDontSee('already held by '.$employment->employee_no)
            ->assertDontSee('Device user ID is already held')
            ->call('saveEnrolment')
            ->assertHasNoErrors()
            ->assertDontSee('already held by '.$employment->employee_no)
            ->assertDontSee('Device user ID is already held');
    }

    public function test_fingerprint_enrolment_sends_for_approval(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company);
        DeviceGroup::factory()->create(['code' => 'NIT', 'name' => 'Nittambuwa', 'is_active' => true]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->set('deviceGroup', 'NIT')
            ->set('deviceUserId', 55)
            ->set('enrolFrom', '2026-01-01')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $this->assertSame(0, BiometricEnrolment::query()->count());

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        $this->assertSame(1, BiometricEnrolment::query()->where('employment_id', $employment->id)->where('device_user_id', 55)->count());
    }

    public function test_ot_mode_sends_for_approval_without_changing_shift(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::NONE]);
        $shiftId = $employment->timeProfiles()->sole()->shift_id;

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertSee('OT mode')
            ->set('otMode', OtMode::EVENING->value)
            ->set('otEffectiveFrom', '2026-06-01')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $profiles = app(TimeProfileService::class);
        $this->assertSame(OtMode::NONE, $profiles->on($employment, '2026-06-01')->ot_mode);

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        $before = $profiles->on($employment, '2026-05-31');
        $after = $profiles->on($employment, '2026-06-01');

        $this->assertSame(OtMode::NONE, $before->ot_mode);
        $this->assertSame($shiftId, $before->shift_id);
        $this->assertSame(OtMode::EVENING, $after->ot_mode);
        $this->assertSame($shiftId, $after->shift_id);
        $this->assertSame($before->attendance_mode, $after->attendance_mode);
        $this->assertSame($before->late_deduction, $after->late_deduction);
    }

    public function test_late_deduction_sends_for_approval_without_changing_shift(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['late_deduction' => false]);
        $shiftId = $employment->timeProfiles()->sole()->shift_id;
        $otMode = $employment->timeProfiles()->sole()->ot_mode;

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->assertSee('Late')
            ->assertSee('Early')
            ->set('lateDeduction', 'YES')
            ->set('lateEffectiveFrom', '2026-06-01')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        $profiles = app(TimeProfileService::class);
        $before = $profiles->on($employment, '2026-05-31');
        $after = $profiles->on($employment, '2026-06-01');

        $this->assertFalse($before->late_deduction);
        $this->assertSame($shiftId, $before->shift_id);
        $this->assertTrue($after->late_deduction);
        $this->assertSame($shiftId, $after->shift_id);
        $this->assertSame($otMode, $after->ot_mode);
        $this->assertSame($before->attendance_mode, $after->attendance_mode);
    }

    public function test_evening_late_sends_for_approval_without_changing_shift(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['evening_late' => true]);
        $shiftId = $employment->timeProfiles()->sole()->shift_id;

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->set('eveningLate', 'NO')
            ->set('shiftEffectiveFrom', '2026-06-01')
            ->call('saveTimeProfileSection')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame('NO', $request->payload['profile']['evening_late']);
        $this->assertArrayNotHasKey('late_deduction', $request->payload['profile']);

        app(ApprovalService::class)->approve($request, auth()->user());

        $profiles = app(TimeProfileService::class);
        $before = $profiles->on($employment, '2026-05-31');
        $after = $profiles->on($employment, '2026-06-01');

        $this->assertTrue($before->evening_late ?? true);
        $this->assertFalse($after->evening_late);
        $this->assertSame($shiftId, $after->shift_id);
    }

    public function test_shift_sends_for_approval_from_a_date_without_changing_ot_or_late(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::EVENING,
            'late_deduction' => true,
        ]);
        $shiftId = $employment->timeProfiles()->sole()->shift_id;

        app(TimeProfileService::class)->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $shiftId,
            'times' => [
                'start_time' => '08:00',
                'end_time' => '17:00',
                'late_from' => '08:15',
                'morning_cutoff' => '10:00',
                'half_day_from' => '12:30',
                'early_leave_from' => '15:00',
            ],
            'breaks' => [],
        ]);

        $next = $this->shift(['name' => 'Night 18:00–02:00']);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment->fresh()])
            ->assertSee('Shift')
            ->set('shiftId', $next->id)
            ->set('shiftEffectiveFrom', '2026-06-01')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        $profiles = app(TimeProfileService::class);
        $before = $profiles->on($employment, '2026-05-31');
        $after = $profiles->on($employment, '2026-06-01');

        $this->assertSame($shiftId, $before->shift_id);
        $this->assertSame(OtMode::EVENING, $before->ot_mode);
        $this->assertTrue($before->late_deduction);
        $this->assertTrue($before->uses_custom_times);
        $this->assertSame($next->id, $after->shift_id);
        $this->assertFalse($after->uses_custom_times);
        $this->assertSame(OtMode::EVENING, $after->ot_mode);
        $this->assertTrue($after->late_deduction);
        $this->assertSame($before->attendance_mode, $after->attendance_mode);
    }

    public function test_ot_mode_without_a_time_profile_shows_an_error(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->set('otEffectiveFrom', '2026-06-01')
            ->set('otMode', OtMode::EVENING->value)
            ->call('save')
            ->assertSee('Nothing was changed.');

        $this->assertSame(0, $employment->timeProfiles()->count());
    }

    public function test_selecting_a_category_shows_its_ot_late_and_break_status(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company);
        $category = EmployeeCategory::factory()->create([
            'early_ot' => true,
            'evening_ot' => false,
            'late_deduction' => true,
            'evening_late' => false,
        ]);
        $category->breaks()->create([
            'name' => 'Lunch',
            'start_time' => '12:00:00',
            'end_time' => '12:30:00',
            'is_paid' => false,
        ]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->set('employeeCategoryId', $category->id)
            ->assertSee('early OT on')
            ->assertSee('evening OT off')
            ->assertSee('morning late on')
            ->assertSee('evening late off')
            ->assertSee('Lunch');
    }

    public function test_edit_form_assigns_early_from_the_category_and_highlights_individual_ot_late_early(): void
    {
        $company = $this->company();
        $category = EmployeeCategory::factory()->create([
            'early_ot' => true,
            'evening_ot' => false,
            'late_deduction' => true,
            'evening_late' => false,
        ]);
        $employment = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::NONE,
            'late_deduction' => false,
        ], ['employee_category_id' => $category->id]);
        $this->assertSame($category->id, $employment->employee_category_id);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment, 'profileSheet' => true])
            ->assertSet('eveningLate', 'NO')
            ->assertSet('otMode', OtMode::NONE->value)
            ->assertSet('lateDeduction', 'NO')
            ->assertSee('early OT on')
            ->assertSee('evening OT off')
            ->assertSee('morning late on')
            ->assertSee('evening late off')
            ->assertDontSee('Default (MORNING)')
            ->assertDontSee('Default (Yes)')
            ->assertDontSee('Default (No)')
            ->assertSeeHtml('time-field-individual');

        $this->assertFalse($employment->timeProfiles()->sole()->evening_late);
    }

    public function test_edit_form_shows_category_assigned_ot_late_early_instead_of_default(): void
    {
        $company = $this->company();
        $category = EmployeeCategory::factory()->create([
            'early_ot' => false,
            'evening_ot' => true,
            'late_deduction' => false,
            'evening_late' => true,
        ]);
        $employment = $this->hired('2026-01-01', $company, ['employee_category_id' => $category->id]);
        app(TimeProfileService::class)->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
            'ot_mode' => null,
            'late_deduction' => null,
            'evening_late' => null,
        ]);
        $employment = $employment->fresh();

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment, 'profileSheet' => true])
            ->assertSet('otMode', OtMode::EVENING->value)
            ->assertSet('lateDeduction', 'NO')
            ->assertSet('eveningLate', 'YES')
            ->assertDontSee('Default (EVENING)')
            ->assertDontSee('Default (No)')
            ->assertDontSee('Default (Yes)')
            ->assertSeeHtml('time-field-category');
    }

    public function test_time_profile_section_save_sends_only_changed_ot_for_approval(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::NONE]);
        $shiftId = $employment->timeProfiles()->sole()->shift_id;

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->set('shiftEffectiveFrom', '2026-06-01')
            ->set('otMode', OtMode::EVENING->value)
            ->call('saveTimeProfileSection')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval')
            ->assertDispatched('employment-updated');

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame('SET_TIME_PROFILE', $request->payload['operation']);
        $this->assertSame('2026-06-01', $request->payload['profile']['effective_from']);
        $this->assertSame(OtMode::EVENING->value, $request->payload['profile']['ot_mode']);
        $this->assertSame($shiftId, (int) $request->payload['profile']['shift_id']);
        $this->assertArrayNotHasKey('late_deduction', $request->payload['profile']);
        $this->assertArrayNotHasKey('evening_late', $request->payload['profile']);
        $this->assertArrayNotHasKey('break_available', $request->payload['profile']);

        $profiles = app(TimeProfileService::class);
        $this->assertSame(OtMode::NONE, $profiles->on($employment, '2026-06-01')?->ot_mode);
        $this->assertSame($shiftId, (int) $profiles->on($employment, '2026-06-01')?->shift_id);

        app(ApprovalService::class)->approve($request, auth()->user());

        $this->assertSame(OtMode::EVENING, $profiles->on($employment->fresh(), '2026-06-01')?->ot_mode);
        $this->assertSame($shiftId, (int) $profiles->on($employment->fresh(), '2026-06-01')?->shift_id);
    }

    public function test_edit_form_staff_category_change_sends_reason_without_effective_date(): void
    {
        $company = $this->company();
        $from = StaffWorkCategory::factory()->create(['name' => 'Shop And Office']);
        $to = StaffWorkCategory::factory()->create(['name' => 'Wages Board']);
        $employment = $this->hired('2026-01-01', $company, ['staff_work_category_id' => $from->id]);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, [
            'employment' => $employment,
            'unifiedApprovalSave' => true,
            'profileSheet' => true,
        ])
            ->assertSee('Employment Regulations')
            ->assertDontSee('Office / shop category')
            ->set('staffWorkCategoryId', $to->id)
            ->call('saveFromEditForm', 'Moved to wages', '2026-12-19')
            ->assertHasNoErrors();

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame('UPDATE_STAFF_CATEGORY', $request->payload['operation']);
        $this->assertSame($to->id, (int) $request->payload['staff_work_category_id']);
        $this->assertSame('Moved to wages', $request->payload['reason']);
        $this->assertArrayNotHasKey('from', $request->payload);
        $this->assertArrayNotHasKey('on', $request->payload);
        $this->assertArrayNotHasKey('effective_from', $request->payload);
    }

    public function test_employment_details_section_save_does_not_create_other_requests(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::NONE]);
        $shiftId = $employment->timeProfiles()->sole()->shift_id;

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->set('hostelAvailable', true)
            ->set('otMode', OtMode::EVENING->value)
            ->call('saveEmploymentDetailsSection')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame('UPDATE_EMPLOYMENT_DETAILS', $request->payload['operation']);
        $this->assertTrue($request->payload['details']['hostel_available']);

        $this->assertFalse($employment->fresh()->hostel_available);
        $this->assertSame(OtMode::NONE, app(TimeProfileService::class)->on($employment->fresh(), '2026-06-01')?->ot_mode);
        $this->assertSame($shiftId, (int) app(TimeProfileService::class)->on($employment->fresh(), '2026-06-01')?->shift_id);
    }

    public function test_edit_form_time_profile_save_uses_the_popup_year_and_month(): void
    {
        $this->travelTo('2026-12-20');

        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::NONE,
            'late_deduction' => false,
            'evening_late' => true,
        ]);
        $next = $this->shift(['name' => 'Night 18:00–02:00']);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, [
            'employment' => $employment,
            'unifiedApprovalSave' => true,
            'profileSheet' => true,
        ])
            ->set('shiftId', $next->id)
            ->set('otMode', OtMode::EVENING->value)
            ->set('lateDeduction', 'YES')
            ->set('eveningLate', 'NO')
            ->call('saveFromEditForm', 'July time profile', '2026-07-01')
            ->assertHasNoErrors()
            ->assertDispatched('employment-updated');

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame('SET_TIME_PROFILE', $request->payload['operation']);
        $this->assertSame('2026-07-01', $request->payload['profile']['effective_from']);
        $this->assertSame($next->id, (int) $request->payload['profile']['shift_id']);
        $this->assertSame(OtMode::EVENING->value, $request->payload['profile']['ot_mode']);
        $this->assertSame('YES', $request->payload['profile']['late_deduction']);
        $this->assertSame('NO', $request->payload['profile']['evening_late']);
    }

    public function test_edit_form_time_profile_approve_closes_the_previous_row(): void
    {
        $this->travelTo('2026-12-20');

        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::NONE,
            'late_deduction' => false,
            'evening_late' => true,
        ]);
        $originalShiftId = $employment->timeProfiles()->sole()->shift_id;
        $next = $this->shift(['name' => 'Night 18:00–02:00']);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, [
            'employment' => $employment,
            'unifiedApprovalSave' => true,
            'profileSheet' => true,
        ])
            ->set('shiftId', $next->id)
            ->set('otMode', OtMode::EVENING->value)
            ->set('lateDeduction', 'YES')
            ->set('eveningLate', 'NO')
            ->call('saveFromEditForm', 'July time profile', '2026-07-01')
            ->assertHasNoErrors();

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        $january = EmploymentTimeProfile::query()
            ->where('employment_id', $employment->id)
            ->whereDate('effective_from', '2026-01-01')
            ->sole();
        $july = app(TimeProfileService::class)->on($employment->fresh(), '2026-07-01');

        $this->assertSame('2026-06-30', $january->effective_to?->toDateString());
        $this->assertSame($originalShiftId, (int) $january->shift_id);
        $this->assertSame(OtMode::NONE, $january->ot_mode);
        $this->assertSame('2026-07-01', $july?->effective_from->toDateString());
        $this->assertNull($july?->effective_to);
        $this->assertSame($next->id, (int) $july?->shift_id);
        $this->assertSame(OtMode::EVENING, $july?->ot_mode);
        $this->assertTrue($july?->late_deduction);
        $this->assertFalse($july?->evening_late);
    }

    public function test_edit_form_time_profile_same_month_updates_the_existing_row(): void
    {
        $this->travelTo('2026-12-20');

        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company, [
            'ot_mode' => OtMode::NONE,
            'late_deduction' => false,
            'evening_late' => true,
        ]);
        $next = $this->shift(['name' => 'Night 18:00–02:00']);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EditEmploymentStep::class, [
            'employment' => $employment,
            'unifiedApprovalSave' => true,
            'profileSheet' => true,
        ])
            ->set('shiftId', $next->id)
            ->set('otMode', OtMode::EVENING->value)
            ->call('saveFromEditForm', 'July time profile', '2026-07-01')
            ->assertHasNoErrors();

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        Livewire::test(EditEmploymentStep::class, [
            'employment' => $employment->fresh(),
            'unifiedApprovalSave' => true,
            'profileSheet' => true,
        ])
            ->set('otMode', OtMode::BOTH->value)
            ->set('lateDeduction', 'YES')
            ->set('eveningLate', 'NO')
            ->call('saveFromEditForm', 'July correction', '2026-07-01')
            ->assertHasNoErrors();

        app(ApprovalService::class)->approve(
            ApprovalRequest::canonical()->where('status', ApprovalStatus::PENDING)->sole(),
            auth()->user(),
        );

        $rows = EmploymentTimeProfile::query()
            ->where('employment_id', $employment->id)
            ->orderBy('effective_from')
            ->get();
        $january = $rows->first();
        $july = $rows->last();

        $this->assertCount(2, $rows);
        $this->assertSame('2026-01-01', $january->effective_from->toDateString());
        $this->assertSame('2026-06-30', $january->effective_to?->toDateString());
        $this->assertSame(OtMode::NONE, $january->ot_mode);
        $this->assertSame('2026-07-01', $july->effective_from->toDateString());
        $this->assertNull($july->effective_to);
        $this->assertSame($next->id, (int) $july->shift_id);
        $this->assertSame(OtMode::BOTH, $july->ot_mode);
        $this->assertTrue($july->late_deduction);
        $this->assertFalse($july->evening_late);
    }

    public function test_meal_checkboxes_show_pay_rate_amounts_and_meals_total(): void
    {
        $this->seed(PayComponentSeeder::class);
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company);
        $this->loginAs('hr-manager', $company);

        $rates = app(PayRateService::class);
        foreach (['BREAKFAST' => '300.00', 'LUNCH' => '400.00'] as $code => $amount) {
            $component = PayComponent::query()->where('code', $code)->firstOrFail();
            $rates->create([
                'company_id' => $company->id,
                'pay_component_id' => $component->id,
                'amount' => $amount,
                'effective_from' => '2026-01-01',
                'status' => 'ACTIVE',
            ]);
        }

        Livewire::test(EditEmploymentStep::class, ['employment' => $employment])
            ->set('foodBreakfast', true)
            ->assertSet('breakfastAmount', '300.00')
            ->set('foodLunch', true)
            ->assertSet('lunchAmount', '400.00')
            ->assertSet('mealsAmount', '700.00')
            ->assertSee('Meals')
            ->assertSee('700.00');
    }
}
