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
            ->assertSee('Performance allowance')
            ->assertDontSee('Component code')
            ->call('open', $req->id)
            ->assertSee('Component')
            ->assertSee('Performance allowance')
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
}
