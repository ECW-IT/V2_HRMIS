<?php

namespace Modules\Attendance\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Exceptions\InvalidOtDecision;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Models\TimecardDecisionLog;
use Modules\Attendance\Services\LateApprovalService;
use Modules\Attendance\Services\LateWaiverService;
use Modules\Attendance\Services\TimecardService;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LateApprovalServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private LateApprovalService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->svc = app(LateApprovalService::class);
    }

    private function punch(Employment $e, string $at): Punch
    {
        return Punch::factory()->create([
            'employment_id' => $e->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => $at,
        ]);
    }

    private function lateDay(Employment $e, string $date = '2026-12-01'): Timecard
    {
        $this->punch($e, "{$date} 08:36:00");
        $this->punch($e, "{$date} 17:00:00");

        return app(TimecardService::class)->compute($e, $date);
    }

    private function approver(Employment $e): User
    {
        return User::factory()
            ->forCompanies([$e->company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);
    }

    public function test_approve_all_computed_late(): void
    {
        $e = $this->profiled('2026-01-01', profile: ['late_deduction' => true]);
        $t = $this->lateDay($e);
        $by = $this->approver($e);
        $t = $this->svc->approve($t, $by);
        $this->assertSame([30, $by->id], [$t->late_approved_minutes, $t->late_decided_by]);
        $this->assertNotNull($t->late_decided_at);
        $this->assertFalse((bool) $t->late_waived);
        $log = TimecardDecisionLog::sole();
        $this->assertSame(['LATE_APPROVED', null, 30, $by->id], [$log->kind, $log->old_value, $log->new_value, $log->user_id]);
    }

    public function test_approve_stores_morning_late_plus_early_out(): void
    {
        $e = $this->profiled('2026-01-01', profile: ['late_deduction' => true, 'evening_late' => true]);
        $this->punch($e, '2026-12-01 08:36:00');
        $this->punch($e, '2026-12-01 16:00:00');
        $t = app(TimecardService::class)->compute($e, '2026-12-01');
        $computed = (int) $t->late_in_minutes + (int) $t->early_out_minutes;
        $this->assertSame(30, (int) $t->late_in_minutes);
        $this->assertGreaterThan(0, (int) $t->early_out_minutes);
        $by = $this->approver($e);
        $t = $this->svc->approve($t, $by);
        $this->assertSame($computed, (int) $t->late_approved_minutes);
        $this->assertSame($computed, LateWaiverService::chargeable($t));
    }

    public function test_day_without_computed_late_or_with_an_exception_cannot_be_approved(): void
    {
        $e = $this->profiled('2026-01-01', profile: ['late_deduction' => true]);
        $by = $this->approver($e);
        $this->punch($e, '2026-12-01 08:00:00');
        $this->punch($e, '2026-12-01 17:00:00');
        $none = app(TimecardService::class)->compute($e, '2026-12-01');
        try {
            $this->svc->approve($none, $by);
            $this->fail();
        } catch (InvalidOtDecision) {
            $this->addToAssertionCount(1);
        }

        $late = $this->lateDay($e, '2026-12-02');
        app(LateWaiverService::class)->waive($late, $by, 'Company bus broke down');
        try {
            $this->svc->approve($late->fresh(), $by);
            $this->fail();
        } catch (InvalidOtDecision) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_approval_needs_permission(): void
    {
        $e = $this->profiled('2026-01-01', profile: ['late_deduction' => true]);
        $t = $this->lateDay($e);
        $officer = User::factory()
            ->forCompanies([$e->company])
            ->withRole('hr-officer')
            ->create(['must_change_password' => false]);
        try {
            $this->svc->approve($t, $officer);
            $this->fail();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_closed_period_can_still_be_approved(): void
    {
        Carbon::setTestNow('2027-01-05 09:00:00');
        $e = $this->profiled('2026-01-01', profile: ['late_deduction' => true]);
        $t = $this->lateDay($e);
        $pp = app(PayPeriodService::class);
        $pp->markClosed($pp->forDate($e->company_id, '2026-12-01'), null);

        $approved = $this->svc->approve($t->fresh(), $this->approver($e));
        $this->assertNotNull($approved->late_decided_at);
        $this->assertSame(30, (int) $approved->late_approved_minutes);
    }
}
