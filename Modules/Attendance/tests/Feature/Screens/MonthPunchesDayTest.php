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
use Modules\Attendance\Livewire\MonthPunches;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\Device;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Services\DeviceService;
use Modules\Attendance\Services\EnrolmentService;
use Modules\Attendance\Services\PunchIngestService;
use Modules\Attendance\Services\TimecardService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;
use Modules\Workflow\Services\ApprovalService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class MonthPunchesDayTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31 20:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_day_mode_lists_department_employees_with_empty_times(): void
    {
        $company = $this->company();
        $department = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'Paint',
            'is_active' => true,
        ]);
        $inDept = $this->hired('2026-01-01', $company, [], $this->person(['name_with_initials' => 'A. Inside']));
        $inDept->currentAssignment()->update(['org_unit_id' => $department->id]);
        $otherDept = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'IT',
            'is_active' => true,
        ]);
        $outside = $this->hired('2026-01-01', $company, [], $this->person(['name_with_initials' => 'B. Outside']));
        $outside->currentAssignment()->update(['org_unit_id' => $otherDept->id]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(MonthPunches::class)
            ->set('mode', 'day')
            ->set('date', '2026-12-01')
            ->set('departmentId', (string) $department->id)
            ->call('loadMonth')
            ->assertSet('loaded', true)
            ->assertSee('A. Inside')
            ->assertSee($inDept->employee_no)
            ->assertDontSee('B. Outside')
            ->assertDontSee($outside->employee_no)
            ->assertSeeHtml('Emp Code</th>')
            ->assertSeeHtml('>In</th>')
            ->assertSeeHtml('>Out</th>');
    }

    public function test_day_mode_prefills_first_and_last_punch_times(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company, [], $this->person(['name_with_initials' => 'C. Punched']));
        app(EnrolmentService::class)->enrol($employment, 'NIT', 116, '2026-01-01');
        $device = $this->terminal('GED7243600417', 'Nittambuwa', 'NIT');
        app(PunchIngestService::class)->ingest($device, [
            $this->punchPayload(116, '2026-12-01 08:15:00'),
            $this->punchPayload(116, '2026-12-01 17:30:00'),
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(MonthPunches::class)
            ->set('mode', 'day')
            ->set('date', '2026-12-01')
            ->call('loadMonth')
            ->assertSee('C. Punched')
            ->assertSee($employment->employee_no)
            ->assertSet('rows.0.days.0.in', '08:15:00')
            ->assertSet('rows.0.days.0.out', '17:30:00');
    }

    public function test_day_mode_manager_save_submits_pending_adjustments(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company, [], $this->person(['name_with_initials' => 'D. Editable']));
        app(EnrolmentService::class)->enrol($employment, 'NIT', 220, '2026-01-01');
        $this->terminal('GED7243600999', 'Nittambuwa', 'NIT');

        $manager = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(MonthPunches::class)
            ->set('mode', 'day')
            ->set('date', '2026-12-01')
            ->call('loadMonth')
            ->assertSet('loaded', true)
            ->set('rows.0.days.0.in', '08:00')
            ->set('rows.0.days.0.out', '17:00')
            ->call('saveMonth')
            ->assertSet('noticeTone', 'success')
            ->assertSet('notice', fn (string $n): bool => str_contains($n, 'submitted for approval'))
            ->assertSet('rows.0.days.0.in', '')
            ->assertSet('rows.0.days.0.out', '');

        $this->assertSame(0, Punch::query()->where('employment_id', $employment->id)->count());
        $pending = AttendanceAdjustment::query()
            ->where('employment_id', $employment->id)
            ->where('status', AdjustmentStatus::PENDING)
            ->get();
        $this->assertCount(2, $pending);

        $approver = User::factory()
            ->forCompanies([$company])
            ->withRole('hr-manager')
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);

        foreach ($pending as $adjustment) {
            app(ApprovalService::class)->approve($adjustment->approvalRequest, $approver);
        }

        $this->assertSame(2, AttendanceAdjustment::query()
            ->where('employment_id', $employment->id)
            ->where('type', AdjustmentType::ADD_PUNCH)
            ->where('status', AdjustmentStatus::APPROVED)
            ->count());

        $this->actingAs($manager);
        CompanyContext::set($company->id);

        $component = Livewire::test(MonthPunches::class)
            ->set('mode', 'day')
            ->set('date', '2026-12-01')
            ->call('loadMonth')
            ->assertSet('rows.0.days.0.in', '08:00:00')
            ->assertSet('rows.0.days.0.out', '17:00:00');

        $component
            ->set('rows.0.days.0.in', '')
            ->set('rows.0.days.0.out', '')
            ->call('saveMonth')
            ->assertSet('noticeTone', 'success')
            ->assertSet('rows.0.days.0.in', '')
            ->assertSet('rows.0.days.0.out', '');

        $this->assertSame(0, AttendanceAdjustment::query()
            ->where('employment_id', $employment->id)
            ->where('type', AdjustmentType::ADD_PUNCH)
            ->where('status', AdjustmentStatus::APPROVED)
            ->count());
        $this->assertSame([], app(TimecardService::class)->effectivePunches((int) $employment->id, '2026-12-01'));
    }

    public function test_day_mode_officer_save_submits_pending_adjustments(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company, [], $this->person(['name_with_initials' => 'H. Officer']));
        app(EnrolmentService::class)->enrol($employment, 'NIT', 501, '2026-01-01');
        $this->terminal('GED7243600666', 'Nittambuwa', 'NIT');

        $officer = $this->loginAs('hr-officer', $company);
        $officer->givePermissionTo('approval.act');
        CompanyContext::set($company->id);

        Livewire::test(MonthPunches::class)
            ->set('mode', 'day')
            ->set('date', '2026-12-01')
            ->call('loadMonth')
            ->set('rows.0.days.0.in', '08:00')
            ->set('rows.0.days.0.out', '17:00')
            ->call('saveMonth')
            ->assertSet('noticeTone', 'success')
            ->assertSet('notice', fn (string $n): bool => str_contains($n, 'submitted for approval'))
            ->assertSet('rows.0.days.0.in', '')
            ->assertSet('rows.0.days.0.out', '');

        $this->assertSame(0, Punch::query()->where('employment_id', $employment->id)->count());
        $pending = AttendanceAdjustment::query()
            ->where('employment_id', $employment->id)
            ->where('status', AdjustmentStatus::PENDING)
            ->get();
        $this->assertCount(2, $pending);

        $manager = User::factory()
            ->forCompanies([$company])
            ->withRole('hr-manager')
            ->withPermissions('approval.act')
            ->create(['must_change_password' => false]);

        foreach ($pending as $adjustment) {
            app(ApprovalService::class)->approve($adjustment->approvalRequest, $manager);
        }

        $this->assertSame(2, AttendanceAdjustment::query()
            ->where('employment_id', $employment->id)
            ->where('status', AdjustmentStatus::APPROVED)
            ->count());

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(MonthPunches::class)
            ->set('mode', 'day')
            ->set('date', '2026-12-01')
            ->call('loadMonth')
            ->assertSet('rows.0.days.0.in', '08:00:00')
            ->assertSet('rows.0.days.0.out', '17:00:00');
    }

    public function test_day_mode_applies_same_in_and_out_to_all_rows(): void
    {
        $company = $this->company();
        $first = $this->hired('2026-01-01', $company, [], $this->person(['name_with_initials' => 'E. One']));
        $second = $this->hired('2026-01-01', $company, [], $this->person(['name_with_initials' => 'F. Two']));
        app(EnrolmentService::class)->enrol($first, 'NIT', 301, '2026-01-01');
        app(EnrolmentService::class)->enrol($second, 'NIT', 302, '2026-01-01');
        $this->terminal('GED7243600888', 'Nittambuwa', 'NIT');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(MonthPunches::class)
            ->set('mode', 'day')
            ->set('date', '2026-12-01')
            ->call('loadMonth')
            ->set('bulkIn', '08:00')
            ->set('bulkOut', '17:00')
            ->call('applySameTimes')
            ->assertSet('noticeTone', 'success')
            ->assertSet('notice', fn (string $n): bool => str_contains($n, 'Click Save'))
            ->assertSet('rows.0.days.0.in', '08:00')
            ->assertSet('rows.0.days.0.out', '17:00')
            ->assertSet('rows.1.days.0.in', '08:00')
            ->assertSet('rows.1.days.0.out', '17:00');

        $this->assertSame(0, Punch::query()->whereIn('employment_id', [$first->id, $second->id])->count());
        $this->assertSame(0, AttendanceAdjustment::query()
            ->whereIn('employment_id', [$first->id, $second->id])
            ->where('status', AdjustmentStatus::PENDING)
            ->count());

        Livewire::test(MonthPunches::class)
            ->set('mode', 'day')
            ->set('date', '2026-12-01')
            ->call('loadMonth')
            ->set('bulkIn', '08:00')
            ->set('bulkOut', '17:00')
            ->call('applySameTimes')
            ->call('saveMonth');

        $this->assertSame(0, Punch::query()->whereIn('employment_id', [$first->id, $second->id])->count());
        $this->assertSame(4, AttendanceAdjustment::query()
            ->whereIn('employment_id', [$first->id, $second->id])
            ->where('type', AdjustmentType::ADD_PUNCH)
            ->where('status', AdjustmentStatus::PENDING)
            ->count());
    }

    public function test_employee_mode_applies_same_in_and_out_to_all_days(): void
    {
        $company = $this->company();
        $employment = $this->hired('2026-01-01', $company, [], $this->person(['name_with_initials' => 'G. Month']));
        app(EnrolmentService::class)->enrol($employment, 'NIT', 401, '2026-01-01');
        $this->terminal('GED7243600777', 'Nittambuwa', 'NIT');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $component = Livewire::test(MonthPunches::class)
            ->set('mode', 'employee')
            ->set('month', '2026-12')
            ->set('employeeNo', $employment->employee_no)
            ->call('loadMonth')
            ->assertSet('loaded', true)
            ->set('bulkIn', '08:30')
            ->set('bulkOut', '17:30')
            ->call('applySameTimes')
            ->assertSet('noticeTone', 'success')
            ->assertSet('notice', fn (string $n): bool => str_contains($n, 'Click Save'));

        $days = $component->get('rows.0.days');
        $this->assertNotEmpty($days);
        $this->assertSame('08:30', $days[0]['in']);
        $this->assertSame('17:30', $days[0]['out']);
        $this->assertSame(0, AttendanceAdjustment::query()
            ->where('employment_id', $employment->id)
            ->where('status', AdjustmentStatus::PENDING)
            ->count());

        $component->call('saveMonth');

        $this->assertGreaterThanOrEqual(
            2,
            AttendanceAdjustment::query()
                ->where('employment_id', $employment->id)
                ->where('type', AdjustmentType::ADD_PUNCH)
                ->where('status', AdjustmentStatus::PENDING)
                ->count(),
        );
        $this->assertStringNotContainsString('Save to store', (string) $component->get('notice'));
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

    /** @return array{device_user_id: int, punched_at: string, verify_mode: int, state: int} */
    private function punchPayload(int $deviceUserId, string $punchedAt): array
    {
        return [
            'device_user_id' => $deviceUserId,
            'punched_at' => $punchedAt,
            'verify_mode' => 1,
            'state' => 0,
        ];
    }
}
