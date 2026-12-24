<?php

namespace Modules\Leave\Tests\Feature;

use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Models\Device;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Services\DeviceService;
use Modules\Attendance\Services\EnrolmentService;
use Modules\Attendance\Services\PunchIngestService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Enums\LedgerEntryKind;
use Modules\Leave\Livewire\LeaveCalendar;
use Modules\Leave\Models\LeaveLedgerEntry;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveRosterService;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Models\Location;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LeaveVoidIfAttendedTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private int $ml;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->seed(LeaveSeeder::class);
        $this->ml = (int) LeaveType::query()->where('code', 'ML')->value('id');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_approved_leave_is_cancelled_when_a_punch_exists(): void
    {
        $employment = $this->profiled('2026-01-01');
        $hr = $this->loginAs('hr-manager', $employment->company);
        $leave = app(LeaveService::class)->request(
            $employment,
            $this->ml,
            '2026-12-08',
            LeavePortion::FULL,
            $hr,
            ['pre_approved' => true],
        );

        Punch::factory()->create([
            'employment_id' => $employment->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => '2026-12-08 08:00:00',
        ]);

        $cancelled = app(LeaveService::class)->voidIfAttended((int) $employment->id, '2026-12-08');

        $this->assertNotNull($cancelled);
        $this->assertSame(LeaveStatus::CANCELLED, $leave->fresh()->status);
        $this->assertTrue(LeaveLedgerEntry::query()
            ->where('leave_request_id', $leave->id)
            ->where('kind', LedgerEntryKind::RESTORED->value)
            ->where('note', 'Cancelled — attendance punch recorded')
            ->exists());
    }

    public function test_pending_leave_is_cancelled_when_a_punch_exists(): void
    {
        $employment = $this->profiled('2026-01-01');
        $officer = $this->loginAs('hr-officer', $employment->company);
        $leave = LeaveRequest::query()->create([
            'company_id' => $employment->company_id,
            'employment_id' => $employment->id,
            'leave_type_id' => $this->ml,
            'date' => '2026-12-09',
            'portion' => LeavePortion::FULL,
            'days' => 1.0,
            'status' => LeaveStatus::PENDING,
            'requested_by' => $officer->id,
        ]);
        $this->assertSame(LeaveStatus::PENDING, $leave->status);

        Punch::factory()->create([
            'employment_id' => $employment->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => '2026-12-09 08:15:00',
        ]);

        app(LeaveService::class)->voidIfAttended((int) $employment->id, '2026-12-09');

        $this->assertSame(LeaveStatus::CANCELLED, $leave->fresh()->status);
    }

    public function test_approved_leave_without_punch_stays_approved(): void
    {
        $employment = $this->profiled('2026-01-01');
        $hr = $this->loginAs('hr-manager', $employment->company);
        $leave = app(LeaveService::class)->request(
            $employment,
            $this->ml,
            '2026-12-08',
            LeavePortion::FULL,
            $hr,
            ['pre_approved' => true],
        );

        $this->assertNull(app(LeaveService::class)->voidIfAttended((int) $employment->id, '2026-12-08'));
        $this->assertSame(LeaveStatus::APPROVED, $leave->fresh()->status);
    }

    public function test_punch_ingest_cancels_approved_leave_for_that_day(): void
    {
        $employment = $this->profiled('2026-01-01');
        $hr = $this->loginAs('hr-manager', $employment->company);
        $leave = app(LeaveService::class)->request(
            $employment,
            $this->ml,
            '2026-12-01',
            LeavePortion::FULL,
            $hr,
            ['pre_approved' => true],
        );
        app(EnrolmentService::class)->enrol($employment, 'NIT', 501, '2026-01-01');
        $device = $this->terminal('GED7243600501', 'Nittambuwa', 'NIT');

        app(PunchIngestService::class)->ingest($device, [[
            'device_user_id' => 501,
            'punched_at' => '2026-12-01 08:00:00',
            'verify_mode' => 1,
            'state' => 0,
        ]]);

        $this->assertSame(LeaveStatus::CANCELLED, $leave->fresh()->status);
    }

    public function test_leave_roster_reconciles_and_hides_punched_leave(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $employment->person->update(['name_with_initials' => 'P. Punched']);
        $hr = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        app(LeaveService::class)->request(
            $employment,
            $this->ml,
            '2026-12-02',
            LeavePortion::FULL,
            $hr,
            ['pre_approved' => true],
        );
        Punch::factory()->create([
            'employment_id' => $employment->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => '2026-12-02 08:00:00',
        ]);

        $roster = app(LeaveRosterService::class)->build('2026-12', $company->id);
        $employee = collect($roster['groups'])
            ->flatMap(fn (array $group) => $group['employees'])
            ->firstWhere('employment_id', $employment->id);

        $this->assertNotNull($employee);
        $this->assertSame([], $employee['days']);
        $this->assertSame(0.0, $employee['leave_count']);
        $this->assertSame(
            LeaveStatus::CANCELLED,
            LeaveRequest::query()->where('employment_id', $employment->id)->value('status'),
        );
    }

    public function test_leave_calendar_reconciles_and_hides_punched_leave(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $employment->person->update(['name_with_initials' => 'C. Calendar']);
        $orgUnitId = (string) $employment->currentAssignment()->org_unit_id;
        $hr = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        app(LeaveService::class)->request(
            $employment,
            $this->ml,
            '2026-12-03',
            LeavePortion::FULL,
            $hr,
            ['pre_approved' => true],
        );
        Punch::factory()->create([
            'employment_id' => $employment->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => '2026-12-03 08:00:00',
        ]);

        Livewire::test(LeaveCalendar::class)
            ->set('month', '2026-12')
            ->set('orgUnitId', $orgUnitId)
            ->assertDontSee('C. Calendar');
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
