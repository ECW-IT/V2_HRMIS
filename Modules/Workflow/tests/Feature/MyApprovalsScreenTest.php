<?php

namespace Modules\Workflow\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Services\AdjustmentService;
use Modules\CoreHr\Services\EmploymentRequestService;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationRequestService;
use Modules\Workflow\Enums\ApprovalActionType;
use Modules\Workflow\Enums\ApprovalStatus;
use Modules\Workflow\Enums\ApproverType;
use Modules\Workflow\Livewire\MyApprovals;
use Modules\Workflow\Models\ApprovalDefinition;
use Modules\Workflow\Services\ApprovalService;
use Modules\Workflow\Support\ApprovalReviewPresenter;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\HrFixtures;
use Tests\Support\Probe\ProbeApprovalHandler;
use Tests\Support\Probe\ScopedProbe;
use Tests\TestCase;

class MyApprovalsScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private Company $c;

    private ApprovalDefinition $definition;

    private ScopedProbe $probe;

    private ApprovalService $svc;

    protected function setUp(): void
    {
        parent::setUp();

        ProbeApprovalHandler::$calls = 0;
        ProbeApprovalHandler::$shouldFail = false;

        Permission::findOrCreate('approval.act');
        foreach (['hr-manager', 'hr-officer', 'super-admin'] as $role) {
            Role::findOrCreate($role);
        }

        $this->svc = app(ApprovalService::class);
        $this->c = Company::factory()->create();
        $this->definition = ApprovalDefinition::query()->create([
            'code' => 'PROBE',
            'name' => 'Probe',
            'is_active' => true,
        ]);
        $this->definition->steps()->create([
            'sequence' => 1,
            'approver_type' => ApproverType::ROLE,
            'approver_ref' => 'hr-manager',
        ]);
        ApprovalService::registerHandler('PROBE', ProbeApprovalHandler::class);
        $this->probe = ScopedProbe::factory()->create(['company_id' => $this->c->id, 'name' => 'A']);
    }

    private function user(string $role): User
    {
        return User::factory()
            ->forCompanies([$this->c])
            ->withRole($role)
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);
    }

    public function test_screen_needs_permission(): void
    {
        $user = User::factory()->forCompanies([$this->c])->create(['must_change_password' => false]);

        $this->actingAs($user)->get(route('approvals.index'))->assertForbidden();
    }

    public function test_waiting_list_shows_all_pending_requests_in_company_for_approval_act_users(): void
    {
        $manager = $this->user('hr-manager');
        $officer = $this->user('hr-officer');

        $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'B'], $officer);

        $otherDef = ApprovalDefinition::query()->create(['code' => 'PROBE_ADMIN', 'name' => 'Admin probe', 'is_active' => true]);
        $otherDef->steps()->create(['sequence' => 1, 'approver_type' => ApproverType::ROLE, 'approver_ref' => 'super-admin']);
        ApprovalService::registerHandler('PROBE_ADMIN', ProbeApprovalHandler::class);
        $this->svc->submit('PROBE_ADMIN', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'C'], $officer);

        $own = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'D'], $manager);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->assertSet('moduleFilter', '')
            ->assertSee('Probe')
            ->assertSee('Admin probe')
            ->assertViewHas('waiting', fn ($waiting) => $waiting->count() === 3);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('open', $own->id)
            ->call('approve')
            ->assertSet('selectedId', null);

        $this->assertSame(ApprovalStatus::APPROVED, $own->fresh()->status);
        $this->assertSame('D', $this->probe->fresh()->name);
    }

    public function test_reject_without_remarks_shows_a_validation_error(): void
    {
        $manager = $this->user('hr-manager');
        $officer = $this->user('hr-officer');
        $req = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'B'], $officer);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('open', $req->id)
            ->set('remarks', '')
            ->call('reject')
            ->assertHasErrors('remarks');
    }

    public function test_approve_selected_approves_only_the_ticked_requests(): void
    {
        $manager = $this->user('hr-manager');
        $officer = $this->user('hr-officer');

        $ticked = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'B'], $officer);
        $unticked = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'C'], $officer);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->set('selectedIds', [$ticked->id])
            ->call('approveSelected')
            ->assertSee('Approved 1, skipped 0.')
            ->assertSet('selectedIds', []);

        $this->assertSame(ApprovalStatus::APPROVED, $ticked->fresh()->status);
        $this->assertSame(ApprovalStatus::PENDING, $unticked->fresh()->status);
        $this->assertSame('B', $this->probe->fresh()->name);
    }

    public function test_type_filter_limits_waiting_list_to_selected_definition(): void
    {
        $manager = $this->user('hr-manager');
        $officer = $this->user('hr-officer');

        $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'B'], $officer);

        $otherDef = ApprovalDefinition::query()->create(['code' => 'PROBE_ADMIN', 'name' => 'Admin probe', 'is_active' => true]);
        $otherDef->steps()->create(['sequence' => 1, 'approver_type' => ApproverType::ROLE, 'approver_ref' => 'hr-manager']);
        ApprovalService::registerHandler('PROBE_ADMIN', ProbeApprovalHandler::class);
        $this->svc->submit('PROBE_ADMIN', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'C'], $officer);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('clearModuleFilter')
            ->assertViewHas('waitingCount', 2)
            ->assertViewHas('waiting', fn ($waiting) => $waiting->count() === 2)
            ->set('typeFilter', 'PROBE')
            ->assertViewHas('waitingCount', 2)
            ->assertViewHas('waiting', function ($waiting) {
                return $waiting->count() === 1
                    && $waiting->first()->definition->code === 'PROBE';
            })
            ->assertSet('typeFilter', 'PROBE');
    }

    public function test_personal_change_review_shows_clear_field_diffs(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $employment = $this->hired();
        $employment->person->update(['calling_name' => 'Avishka']);
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('approval.act', 'employee.update')
            ->create(['must_change_password' => false]);
        $manager = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);

        $req = app(EmploymentRequestService::class)->request($officer, 'UPDATE_PERSON', $employment, [
            'person' => ['calling_name' => 'Sunil'],
            'reason' => 'Personal details update',
        ]);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('open', $req->id)
            ->assertSee('Personal details')
            ->assertSee('Calling name')
            ->assertSee('Avishka')
            ->assertSee('Sunil')
            ->assertSee('Reason')
            ->assertDontSee('"calling_name"');
    }

    public function test_employment_regulations_list_shows_reason_on_the_same_row_without_effective_date(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $from = StaffWorkCategory::factory()->create(['name' => 'Shop And Office']);
        $to = StaffWorkCategory::factory()->create(['name' => 'Wages Board']);
        $employment = $this->hired('2026-01-01', null, ['staff_work_category_id' => $from->id]);
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('approval.act', 'employee.update')
            ->create(['must_change_password' => false]);
        $manager = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);

        $req = app(EmploymentRequestService::class)->request($officer, 'UPDATE_STAFF_CATEGORY', $employment, [
            'staff_work_category_id' => $to->id,
            'reason' => 'Moved to wages',
            'from' => '2026-12-19',
        ]);

        $summary = ApprovalReviewPresenter::listSummary($req, true, false);
        $this->assertCount(1, $summary['changes']);
        $this->assertSame('Employment Regulations', $summary['changes'][0]['field']);
        $this->assertSame('Shop And Office', $summary['changes'][0]['old']);
        $this->assertSame('Wages Board', $summary['changes'][0]['new']);
        $this->assertSame('Moved to wages', $req->fresh()->reason);

        $review = ApprovalReviewPresenter::rows($req);
        $this->assertEqualsCanonicalizing(['Employment Regulations', 'Reason'], array_column($review, 'field'));
        $byField = collect($review)->keyBy('field');
        $this->assertSame('Shop And Office', $byField['Employment Regulations']['current']);
        $this->assertSame('Wages Board', $byField['Employment Regulations']['requested']);
        $this->assertSame('Moved to wages', $byField['Reason']['requested']);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('clearModuleFilter')
            ->assertSee('Employment Regulations')
            ->assertSee('Shop And Office')
            ->assertSee('Wages Board')
            ->assertSee('Reason')
            ->assertSee('Moved to wages')
            ->assertDontSee('Office / shop category')
            ->assertDontSee('Office / Shop Category')
            ->assertDontSee('Effective from')
            ->assertDontSee('Effective date')
            ->call('open', $req->id)
            ->assertSee('Employment Regulations')
            ->assertSee('Reason')
            ->assertSee('Moved to wages')
            ->assertDontSee('Office / shop category')
            ->assertDontSee('Effective from')
            ->assertDontSee('Operation');
    }

    public function test_employment_regulations_review_shows_reason_from_the_matching_edit(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $from = StaffWorkCategory::factory()->create(['name' => 'Shop And Office']);
        $to = StaffWorkCategory::factory()->create(['name' => 'Wages Board']);
        $employment = $this->paid('2026-01-01', null, [], []);
        $employment->update(['staff_work_category_id' => $from->id]);
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->withPermissions('approval.act', 'employee.update', 'compensation.manage')
            ->create(['must_change_password' => false]);
        $manager = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);

        $req = app(EmploymentRequestService::class)->request($officer, 'UPDATE_STAFF_CATEGORY', $employment, [
            'staff_work_category_id' => $to->id,
        ]);
        $comp = app(CompensationRequestService::class)->request($officer, 'SET_COMPENSATION', $employment, [
            'from' => '2026-12-19',
            'basic_salary' => '60000.00',
            'ot_rate_mode' => 'CALCULATED',
            'change_reason' => 'mjk,j',
        ]);
        $comp->update(['requested_at' => $req->requested_at]);

        $review = ApprovalReviewPresenter::rows($req->fresh());
        $this->assertEqualsCanonicalizing(['Employment Regulations', 'Reason'], array_column($review, 'field'));
        $this->assertSame('mjk,j', collect($review)->firstWhere('field', 'Reason')['requested']);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('open', $req->id)
            ->assertSee('Reason')
            ->assertSee('mjk,j')
            ->assertDontSee('Operation');
    }

    public function test_compensation_list_hides_effective_date_and_change_reason(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $employment = $this->paid();
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);
        $manager = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);

        $unchanged = app(CompensationRequestService::class)->request($officer, 'SET_COMPENSATION', $employment, [
            'from' => '2026-12-19',
            'basic_salary' => '60000.00',
            'ot_rate_mode' => 'CALCULATED',
            'ot_rate' => null,
            'attendance_tier_code' => null,
            'change_reason' => 'mjk,j',
        ]);

        $summary = ApprovalReviewPresenter::listSummary($unchanged, true, false);
        $this->assertSame([], $summary['changes']);

        $changed = app(CompensationRequestService::class)->request($officer, 'SET_COMPENSATION', $employment, [
            'from' => '2026-12-19',
            'basic_salary' => '65000.00',
            'ot_rate_mode' => 'CALCULATED',
            'ot_rate' => null,
            'attendance_tier_code' => null,
            'change_reason' => 'Increment',
        ]);

        $changedSummary = ApprovalReviewPresenter::listSummary($changed, true, false);
        $this->assertCount(1, $changedSummary['changes']);
        $this->assertSame('Basic salary', $changedSummary['changes'][0]['field']);
        $this->assertSame('60000.00', $changedSummary['changes'][0]['old']);
        $this->assertSame('65000.00', $changedSummary['changes'][0]['new']);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('clearModuleFilter')
            ->assertSee('Basic salary')
            ->assertSee('60000.00')
            ->assertSee('65000.00')
            ->assertSee('#'.$changed->id)
            ->assertSee('#'.$unchanged->id)
            ->assertDontSee('Effective from')
            ->assertDontSee('Change reason')
            ->assertSee('Reason')
            ->assertSee('mjk,j')
            ->assertSee('Increment')
            ->assertViewHas('waitingCount', 2)
            ->assertViewHas('waiting', fn ($waiting) => $waiting->count() === 2);
    }

    public function test_compensation_component_approval_shows_component_name(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $employment = $this->hired();
        PayComponent::factory()->create([
            'code' => 'PERF',
            'name' => 'Performance allowance',
            'kind' => ComponentKind::EARNING,
            'method' => CalcMethod::FIXED,
        ]);

        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('payroll-officer')
            ->create(['must_change_password' => false]);
        $manager = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);

        $req = app(CompensationRequestService::class)->request($officer, 'ADD_COMPONENT', $employment, [
            'component_code' => 'PERF',
            'amount' => '2500.00',
            'from' => $employment->hire_date->toDateString(),
        ]);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('clearModuleFilter')
            ->assertSee('Performance allowance')
            ->assertSee('2500.00')
            ->assertDontSee('Component code')
            ->call('open', $req->id)
            ->assertSee('Performance allowance')
            ->assertSee('2500.00')
            ->assertDontSee('Component code')
            ->assertDontSee('"component_code"');
    }

    public function test_bank_account_number_is_hidden_without_bank_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $employment = $this->hired();
        [$bank, $branch] = $this->bankWithBranch();
        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('payroll-officer')
            ->create(['must_change_password' => false]);
        $viewer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('line-manager')
            ->create(['must_change_password' => false]);

        $request = app(EmploymentRequestService::class)->request($officer, 'SET_BANK', $employment, [
            'account' => [
                'effective_from' => $employment->hire_date->toDateString(),
                'is_cash' => false,
                'bank_id' => $bank->id,
                'bank_branch_id' => $branch->id,
                'account_no' => '0099887766',
                'account_name' => 'N. Perera',
            ],
        ]);

        Livewire::actingAs($viewer)
            ->test(MyApprovals::class)
            ->call('open', $request->id)
            ->assertSee('Bank account')
            ->assertSee('Hidden')
            ->assertDontSee('0099887766');
    }

    public function test_time_profile_approval_lists_only_changed_fields(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $oldShift = $this->shift(['code' => 'D0800', 'name' => 'Day 08:00']);
        $newShift = $this->shift(['code' => 'D0730', 'name' => 'Day 07:30']);
        $employment = $this->profiled('2026-01-01', null, [
            'shift_id' => $oldShift->id,
            'ot_mode' => OtMode::NONE,
        ]);

        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('approval.act', 'employee.update')
            ->create(['must_change_password' => false]);
        $manager = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);

        $otRequest = app(EmploymentRequestService::class)->request($officer, 'SET_TIME_PROFILE', $employment, [
            'profile' => [
                'effective_from' => '2026-05-12',
                'shift_id' => $oldShift->id,
                'ot_mode' => OtMode::EVENING->value,
            ],
        ]);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->assertSee('OT mode')
            ->assertSee('NONE')
            ->assertSee('EVENING')
            ->assertDontSee('3 fields')
            ->call('open', $otRequest->id)
            ->assertSee('Time profile')
            ->assertSee('OT mode')
            ->assertSee('NONE')
            ->assertSee('EVENING')
            ->assertDontSeeHtml('>Profile</');

        $shiftRequest = app(EmploymentRequestService::class)->request($officer, 'SET_TIME_PROFILE', $employment, [
            'profile' => [
                'effective_from' => '2026-05-12',
                'shift_id' => $newShift->id,
                'times' => null,
            ],
        ]);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->assertSee('Shift')
            ->assertSee('D0730 — Day 07:30')
            ->assertDontSee('3 fields')
            ->call('open', $shiftRequest->id)
            ->assertSee('Shift')
            ->assertSee('D0800 — Day 08:00')
            ->assertSee('D0730 — Day 07:30');
    }

    public function test_attendance_adjustment_shows_employee_and_date_time(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $employment = $this->profiled('2026-01-01');
        $employment->person->update(['name_with_initials' => 'K. Punch']);

        $officer = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-officer')
            ->withPermissions('attendance.adjust', 'approval.act')
            ->create(['must_change_password' => false]);

        $manager = User::factory()
            ->forCompanies([$employment->company])
            ->withRole('hr-manager')
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);

        app(AdjustmentService::class)->addPunch(
            $employment,
            '2026-09-01 08:15:00',
            'Forgot to punch in',
            $officer,
        );

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->assertSee($employment->employee_no)
            ->assertSee('K. Punch')
            ->assertSee('2026-09-01 08:15:00')
            ->assertSee('Date and time')
            ->assertViewHas('moduleCounts', fn (array $counts) => ($counts['attendance'] ?? 0) >= 1)
            ->call('selectModule', 'attendance')
            ->assertSet('moduleFilter', 'attendance')
            ->assertViewHas('waiting', fn ($waiting) => $waiting->count() === 1)
            ->call('selectModule', 'payroll')
            ->assertSet('moduleFilter', 'payroll')
            ->assertViewHas('waiting', fn ($waiting) => $waiting->isEmpty());

        Carbon::setTestNow();
    }

    public function test_waiting_list_shows_action_approve_reject_review_and_reject_selected(): void
    {
        $manager = $this->user('hr-manager');
        $officer = $this->user('hr-officer');

        $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'B'], $officer);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->assertSee('Reject selected')
            ->assertSee('Action')
            ->assertSee('Approve')
            ->assertSee('Reject')
            ->assertSee('Review')
            ->assertSeeHtml('aria-label="Review"')
            ->assertSeeHtml('aria-label="Approve"')
            ->assertSeeHtml('aria-label="Reject"');
    }

    public function test_row_approve_approves_only_that_request(): void
    {
        $manager = $this->user('hr-manager');
        $officer = $this->user('hr-officer');

        $target = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'B'], $officer);
        $other = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'C'], $officer);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('approveRow', $target->id)
            ->assertSee('Approved.');

        $this->assertSame(ApprovalStatus::APPROVED, $target->fresh()->status);
        $this->assertSame(ApprovalStatus::PENDING, $other->fresh()->status);
        $this->assertSame('B', $this->probe->fresh()->name);
    }

    public function test_row_reject_without_remarks_fails_and_with_remarks_rejects(): void
    {
        $manager = $this->user('hr-manager');
        $officer = $this->user('hr-officer');

        $req = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'B'], $officer);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('openReject', $req->id)
            ->set('remarks', '')
            ->call('confirmReject')
            ->assertHasErrors('remarks');

        $this->assertSame(ApprovalStatus::PENDING, $req->fresh()->status);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->call('openReject', $req->id)
            ->set('remarks', 'Not needed')
            ->call('confirmReject')
            ->assertSee('Rejected.');

        $this->assertSame(ApprovalStatus::REJECTED, $req->fresh()->status);
        $this->assertSame('A', $this->probe->fresh()->name);
    }

    public function test_reject_selected_rejects_only_the_ticked_requests(): void
    {
        $manager = $this->user('hr-manager');
        $officer = $this->user('hr-officer');

        $ticked = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'B'], $officer);
        $unticked = $this->svc->submit('PROBE', $this->c->id, ScopedProbe::class, $this->probe->id, ApprovalActionType::UPDATE, ['name' => 'C'], $officer);

        Livewire::actingAs($manager)
            ->test(MyApprovals::class)
            ->set('selectedIds', [$ticked->id])
            ->call('openRejectSelected')
            ->set('remarks', 'Batch reject')
            ->call('confirmReject')
            ->assertSee('Rejected 1, skipped 0.')
            ->assertSet('selectedIds', []);

        $this->assertSame(ApprovalStatus::REJECTED, $ticked->fresh()->status);
        $this->assertSame(ApprovalStatus::PENDING, $unticked->fresh()->status);
        $this->assertSame('A', $this->probe->fresh()->name);
    }
}
