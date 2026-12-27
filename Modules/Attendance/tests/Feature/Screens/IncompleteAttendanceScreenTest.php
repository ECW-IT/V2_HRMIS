<?php

namespace Modules\Attendance\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Livewire\IncompleteAttendance;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\Device;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Services\DeviceService;
use Modules\Attendance\Services\EnrolmentService;
use Modules\Attendance\Services\TimecardService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;
use Modules\Workflow\Services\ApprovalService;
use Tests\Support\HrFixtures;
use Tests\Support\PeriodSummaryHelpers;
use Tests\TestCase;

class IncompleteAttendanceScreenTest extends TestCase
{
    use HrFixtures;
    use PeriodSummaryHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('attendance.incomplete'))->assertRedirect(route('login'));
    }

    public function test_page_needs_timecard_view(): void
    {
        $company = $this->company();
        $user = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($user);

        $this->get(route('attendance.incomplete'))->assertForbidden();
    }

    public function test_default_range_is_the_previous_date(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);

        Livewire::test(IncompleteAttendance::class)
            ->assertSet('from', '2026-12-09')
            ->assertSet('to', '2026-12-09')
            ->assertSee('Incomplete attendance');
    }

    public function test_range_lists_only_incomplete_report_rows(): void
    {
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
        $this->punch($incomplete, '2026-12-09 08:00:00');
        app(TimecardService::class)->compute($incomplete, '2026-12-09');

        $complete = $this->profiled('2026-01-01', $company);
        $complete->person->update(['calling_name' => 'Full Day']);
        $complete->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($complete, '2026-12-09 08:00:00');
        $this->punch($complete, '2026-12-09 17:00:00');
        app(TimecardService::class)->compute($complete, '2026-12-09');

        $absent = $this->profiled('2026-01-01', $company);
        $absent->person->update(['calling_name' => 'No Punch']);
        $absent->currentAssignment()->update(['org_unit_id' => $section->id]);
        app(TimecardService::class)->compute($absent, '2026-12-09');

        $this->seed(LeaveSeeder::class);
        $onLeave = $this->profiled('2026-01-01', $company);
        $onLeave->person->update(['calling_name' => 'On Leave']);
        $onLeave->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->leave($onLeave, 'ML', ['2026-12-09'], LeavePortion::FULL);
        app(TimecardService::class)->compute($onLeave, '2026-12-09');

        $later = $this->profiled('2026-01-01', $company);
        $later->person->update(['calling_name' => 'Next Day']);
        $later->currentAssignment()->update(['org_unit_id' => $section->id]);
        $this->punch($later, '2026-12-08 08:00:00');
        app(TimecardService::class)->compute($later, '2026-12-08');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(IncompleteAttendance::class)
            ->assertSee('Only In')
            ->assertSee($incomplete->employee_no)
            ->assertSet('rows.0.in', '08:00:00')
            ->assertSet('rows.0.out', '')
            ->assertDontSee('Full Day')
            ->assertDontSee('No Punch')
            ->assertDontSee('On Leave')
            ->assertDontSee('Next Day')
            ->set('from', '2026-12-08')
            ->set('to', '2026-12-09')
            ->call('applyFilters')
            ->assertSee('Only In')
            ->assertSee('Next Day')
            ->assertDontSee('Full Day')
            ->assertDontSee('No Punch')
            ->assertDontSee('On Leave');
    }

    public function test_range_lists_super_ot_incomplete_rows(): void
    {
        $company = $this->company();
        $this->allowSuperOt($company);
        $shift = $this->shift(['breaks' => []]);
        $open = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING, 'shift_id' => $shift->id]);
        $open->person->update(['calling_name' => 'Super OT Open']);
        $this->punch($open, '2026-12-09 08:00:00');
        $this->punch($open, '2026-12-09 17:00:00');
        $this->punch($open, '2026-12-09 18:00:00');
        app(TimecardService::class)->compute($open, '2026-12-09');

        $done = $this->profiled('2026-01-01', $company, ['ot_mode' => OtMode::EVENING, 'shift_id' => $shift->id]);
        $done->person->update(['calling_name' => 'Super OT Done']);
        $this->punch($done, '2026-12-09 08:00:00');
        $this->punch($done, '2026-12-09 17:00:00');
        $this->punch($done, '2026-12-09 18:00:00');
        $this->punch($done, '2026-12-09 20:30:00');
        app(TimecardService::class)->compute($done, '2026-12-09');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(IncompleteAttendance::class)
            ->assertSee('Super OT Open')
            ->assertSee('Super OT incomplete')
            ->assertSee('18:00:00')
            ->assertDontSee('Super OT Done')
            ->assertSet('rows.0.status', 'Super OT incomplete')
            ->assertSet('rows.0.super_ot_first', '18:00:00')
            ->assertSet('rows.0.super_ot_last', '');
    }

    public function test_saving_missing_out_submits_pending_adjustment(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $employment->person->update(['calling_name' => 'Needs Out']);
        app(EnrolmentService::class)->enrol($employment, 'NIT', 220, '2026-01-01');
        $this->terminal('GED7243600999', 'Nittambuwa', 'NIT');
        $this->punch($employment, '2026-12-09 08:00:00');
        app(TimecardService::class)->compute($employment, '2026-12-09');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(IncompleteAttendance::class)
            ->assertSee('Needs Out')
            ->set('rows.0.out', '17:00')
            ->set('selected', [$employment->id.'|2026-12-09'])
            ->call('save')
            ->assertSet('noticeTone', 'success')
            ->assertSet('notice', fn (string $notice): bool => str_contains($notice, 'submitted for approval'))
            ->assertSee('Needs Out');

        $this->assertSame(1, Punch::query()->where('employment_id', $employment->id)->count());
        $pending = AttendanceAdjustment::query()
            ->where('employment_id', $employment->id)
            ->where('status', AdjustmentStatus::PENDING)
            ->get();
        $this->assertCount(1, $pending);
        $this->assertSame(AdjustmentType::ADD_PUNCH, $pending[0]->type);
        $this->assertSame('2026-12-09 17:00:00', $pending[0]->punched_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'));

        $approver = User::factory()
            ->forCompanies([$company])
            ->withRole('hr-manager')
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);

        app(ApprovalService::class)->approve($pending[0]->approvalRequest, $approver);

        $this->assertSame(AdjustmentStatus::APPROVED, $pending[0]->fresh()->status);
        $this->assertCount(2, app(TimecardService::class)->effectivePunches((int) $employment->id, '2026-12-09'));

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(IncompleteAttendance::class)
            ->assertDontSee('Needs Out');
    }

    public function test_user_without_adjust_can_view_but_cannot_save(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $employment->person->update(['calling_name' => 'View Only']);
        $this->punch($employment, '2026-12-09 08:00:00');
        app(TimecardService::class)->compute($employment, '2026-12-09');

        $this->loginAs('auditor', $company);
        CompanyContext::set($company->id);

        $this->get(route('attendance.incomplete'))->assertOk();

        Livewire::test(IncompleteAttendance::class)
            ->assertSee('View Only')
            ->assertDontSee('Save')
            ->set('rows.0.out', '17:00')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, AttendanceAdjustment::query()->where('employment_id', $employment->id)->count());
    }

    public function test_save_only_submits_selected_rows(): void
    {
        $company = $this->company();
        $first = $this->profiled('2026-01-01', $company);
        $first->person->update(['calling_name' => 'First Out']);
        app(EnrolmentService::class)->enrol($first, 'NIT', 221, '2026-01-01');
        $second = $this->profiled('2026-01-01', $company);
        $second->person->update(['calling_name' => 'Second Out']);
        app(EnrolmentService::class)->enrol($second, 'NIT', 222, '2026-01-01');
        $this->terminal('GED7243600998', 'Nittambuwa', 'NIT');
        $this->punch($first, '2026-12-09 08:00:00');
        $this->punch($second, '2026-12-09 08:05:00');
        app(TimecardService::class)->compute($first, '2026-12-09');
        app(TimecardService::class)->compute($second, '2026-12-09');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $component = Livewire::test(IncompleteAttendance::class)
            ->assertSee('First Out')
            ->assertSee('Second Out')
            ->call('save')
            ->assertSet('notice', 'Select one or more rows.')
            ->assertSet('noticeTone', 'error');

        $this->assertSame(0, AttendanceAdjustment::query()->count());

        $rows = $component->get('rows');
        $firstIndex = collect($rows)->search(fn (array $row): bool => (int) $row['employment_id'] === (int) $first->id);
        $this->assertNotFalse($firstIndex);

        $component
            ->set('rows.'.$firstIndex.'.out', '17:00')
            ->set('selected', [$first->id.'|2026-12-09'])
            ->call('save')
            ->assertSet('noticeTone', 'success')
            ->assertSee('First Out')
            ->assertSee('Second Out');

        $this->assertSame(1, AttendanceAdjustment::query()->where('employment_id', $first->id)->where('status', AdjustmentStatus::PENDING)->count());
        $this->assertSame(0, AttendanceAdjustment::query()->where('employment_id', $second->id)->count());
    }

    private function terminal(string $serial, string $name, string $group): Device
    {
        [$device] = app(DeviceService::class)->register([
            'serial_no' => $serial,
            'name' => $name,
            'location_id' => Location::factory()->create()->id,
            'device_group' => $group,
        ]);

        return $device;
    }
}
