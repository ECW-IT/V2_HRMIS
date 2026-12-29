<?php

namespace Modules\Attendance\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Enums\SuperOtStatus;
use Modules\Attendance\Exceptions\InvalidAdjustment;
use Modules\Attendance\Exceptions\InvalidPunch;
use Modules\Attendance\Livewire\DayAfterPunches;
use Modules\Attendance\Livewire\MonthPunches;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Services\AdjustmentService;
use Modules\Attendance\Services\DayAfterPunchService;
use Modules\Attendance\Services\ManualPunchService;
use Modules\Attendance\Services\MonthPunchService;
use Modules\Attendance\Services\SummaryService;
use Modules\Attendance\Services\TimecardService;
use Modules\Calendar\Enums\PeriodStatus;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\Workflow\Services\ApprovalService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class DayAfterPunchesTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private Employment $e;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
        config(['attendance.day_start_hour' => 3]);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);

        $this->e = $this->profiled('2026-01-01', profile: ['ot_mode' => 'EVENING']);
        $this->allowSuperOt($this->e->company);
        $this->manager = $this->user('hr-manager');
    }

    private function user(string $role): User
    {
        $user = User::factory()
            ->forCompanies([$this->e->company])
            ->withRole($role)
            ->withPermissions('approval.act', 'attendance.punch.view')
            ->create(['must_change_password' => false]);
        $this->actingAs($user);

        return $user;
    }

    private function punch(string $at, ?Employment $e = null): Punch
    {
        return Punch::factory()->create([
            'employment_id' => ($e ?? $this->e)->id,
            'resolution' => PunchResolution::RESOLVED,
            'punched_at' => $at,
        ]);
    }

    /** @return list<string> */
    private function times(string $date, ?Employment $e = null): array
    {
        return array_map(
            fn ($t) => $t->format('Y-m-d H:i:s'),
            app(TimecardService::class)->effectivePunches((int) ($e ?? $this->e)->id, $date),
        );
    }

    private function card(string $date): ?Timecard
    {
        return Timecard::query()->where('employment_id', $this->e->id)->whereDate('work_date', $date)->first();
    }

    public function test_selected_morning_out_is_moved_and_other_employees_are_unchanged(): void
    {
        auth()->logout();
        $early = $this->profiled('2026-01-01', $this->e->company);
        $other = $this->profiled('2026-01-01', $this->company());
        $this->actingAs($this->manager);

        $this->punch('2026-12-01 08:00:00');
        $out = $this->punch('2026-12-02 04:51:00');
        $this->punch('2026-12-02 06:00:59', $early);
        $this->punch('2026-12-02 06:01:00');

        $hidden = $this->punch('2026-12-02 04:30:00', $other);

        $rows = app(DayAfterPunchService::class)->find('2026-12-02', '06:00', $this->manager);
        $ids = array_column($rows, 'punch_id');
        $this->assertContains($out->id, $ids);
        $this->assertCount(2, $ids);
        $this->assertNotContains($hidden->id, $ids);
        $this->assertNotNull($early);

        $earlyIn = $this->punch('2026-12-02 04:52:00', $early);
        $earlyOut = $this->punch('2026-12-02 16:30:00', $early);

        Livewire::test(MonthPunches::class)->assertSee('Edit night - day after records');

        Livewire::test(DayAfterPunches::class)
            ->call('openDialog')
            ->set('date', '2026-12-02')
            ->call('find')
            ->assertSee($this->e->employee_no)
            ->set('selected', [(string) $out->id])
            ->call('update')
            ->assertHasNoErrors()
            ->assertSee('Moved to 2026-12-01');

        $card = $this->card('2026-12-01');
        $this->assertSame('2026-12-02 04:51:00', $card->last_out->format('Y-m-d H:i:s'));
        // 17:00 to 04:51 = 711 minutes, less 30 minutes dinner, rounded down to 30.
        $this->assertSame(660, (int) $card->ot_evening_minutes);
        $this->assertSame(660, (int) $card->super_ot_minutes);
        $this->assertSame(SuperOtStatus::COMPLETE, $card->super_ot_status);
        $this->assertSame('2026-12-02 04:51:00', $card->super_ot_to->format('Y-m-d H:i:s'));

        $this->assertSame(['2026-12-02 06:01:00'], $this->times('2026-12-02'));
        $this->assertSame(
            [$earlyIn->punched_at->format('Y-m-d H:i:s'), '2026-12-02 06:00:59', $earlyOut->punched_at->format('Y-m-d H:i:s')],
            $this->times('2026-12-02', $early),
        );
        $this->assertSame('2026-12-02 04:51:00', $out->fresh()->punched_at->format('Y-m-d H:i:s'));

        $month = app(MonthPunchService::class)->load('employee', '2026-12', (string) $this->e->employee_no, null);
        $day = $month['rows'][0]['days'][0];
        $this->assertSame('04:51:00', $day['out']);
        $this->assertSame((int) $out->id, $day['out_id']);
        $this->assertSame('06:01:00', $month['rows'][0]['days'][1]['in']);

        $this->assertSame(
            0,
            Punch::query()->where('employment_id', $this->e->id)->forWorkDay('2026-12-02')->whereKey($out->id)->count(),
        );
    }

    public function test_super_ot_with_an_evening_checkout_ends_at_the_moved_punch(): void
    {
        $this->punch('2026-12-01 08:00:00');
        $this->punch('2026-12-01 17:00:00');
        $this->punch('2026-12-01 18:00:00');
        $out = $this->punch('2026-12-02 04:30:00');

        app(AdjustmentService::class)->movePunch($out, '2026-12-01', $this->manager);

        $card = $this->card('2026-12-01');
        // 18:00 to 04:30 = 630 minutes, less 30 minutes dinner.
        $this->assertSame(600, (int) $card->super_ot_minutes);
        $this->assertSame('2026-12-01 18:00:00', $card->super_ot_from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 04:30:00', $card->super_ot_to->format('Y-m-d H:i:s'));
        $this->assertSame(660, (int) $card->ot_evening_minutes);
        $this->assertSame([], $this->times('2026-12-02'));
    }

    public function test_move_and_undo_follow_approval(): void
    {
        $this->punch('2026-12-01 08:00:00');
        $out = $this->punch('2026-12-02 04:51:00');
        $officer = $this->user('hr-officer');
        $svc = app(AdjustmentService::class);

        $move = $svc->movePunch($out, '2026-12-01', $officer);
        $this->assertSame(AdjustmentStatus::PENDING, $move->status);
        $this->assertSame('2026-12-02', $move->approvalRequest->payload['old_work_date']);
        $this->assertSame('2026-12-01', $move->approvalRequest->payload['new_work_date']);
        $this->assertSame(['2026-12-02 04:51:00'], $this->times('2026-12-02'));

        app(ApprovalService::class)->approve($move->approvalRequest, $this->manager);
        $this->assertSame([], $this->times('2026-12-02'));

        $this->actingAs($officer);
        $undo = $svc->undoMove($move->fresh(), $officer);
        $this->assertSame(AdjustmentStatus::PENDING, $undo->status);
        $this->assertSame([], $this->times('2026-12-02'));

        app(ApprovalService::class)->approve($undo->approvalRequest, $this->manager);
        $this->assertSame(AdjustmentStatus::CANCELLED, $move->fresh()->status);
        $this->assertSame(['2026-12-02 04:51:00'], $this->times('2026-12-02'));
        $this->assertNull($this->card('2026-12-01')->last_out);

        $again = $svc->movePunch($out, '2026-12-01', $this->manager);
        $svc->undoMove($again, $this->manager);
        $this->assertSame(['2026-12-02 04:51:00'], $this->times('2026-12-02'));
    }

    public function test_month_end_move_refreshes_both_summaries(): void
    {
        $this->punch('2026-11-30 08:00:00');
        $out = $this->punch('2026-12-01 04:51:00');
        $periods = app(PayPeriodService::class);
        $nov = $periods->ensure($this->e->company, 2026, 11);
        $dec = $periods->ensure($this->e->company, 2026, 12);
        $this->summary($this->e, $nov);
        $this->summary($this->e, $dec);

        $move = app(AdjustmentService::class)->movePunch($out, '2026-11-30', $this->manager);

        $summaries = app(SummaryService::class);
        $this->assertSame(660, (int) $summaries->final($nov)->firstWhere('employment_id', $this->e->id)->super_ot_minutes);
        $this->assertGreaterThan(1, (int) $summaries->final($dec)->max('version'));
        $this->assertSame(['2026-11-30 08:00:00', '2026-12-01 04:51:00'], $this->times('2026-11-30'));

        $month = app(MonthPunchService::class)->load('employee', '2026-11', (string) $this->e->employee_no, null);
        $this->assertSame((int) $out->id, $month['rows'][0]['days'][29]['out_id']);

        app(AdjustmentService::class)->undoMove($move, $this->manager);
        $this->assertSame(0, (int) $summaries->final($nov)->firstWhere('employment_id', $this->e->id)->super_ot_minutes);
    }

    public function test_closed_periods_block_moving_approving_and_undoing(): void
    {
        $this->punch('2026-11-30 08:00:00');
        $out = $this->punch('2026-12-01 04:51:00');
        $periods = app(PayPeriodService::class);
        $nov = $periods->ensure($this->e->company, 2026, 11);
        $dec = $periods->ensure($this->e->company, 2026, 12);
        $svc = app(AdjustmentService::class);

        $dec->update(['status' => PeriodStatus::CLOSED]);
        $this->assertRefused(fn () => $svc->movePunch($out, '2026-11-30', $this->manager), 'That period is closed.');
        $dec->update(['status' => PeriodStatus::OPEN]);

        $officer = $this->user('hr-officer');
        $pending = $svc->movePunch($out, '2026-11-30', $officer);
        $nov->update(['status' => PeriodStatus::CLOSED]);
        $this->actingAs($this->manager);
        $this->assertRefused(
            fn () => app(ApprovalService::class)->approve($pending->approvalRequest, $this->manager),
            'That period is closed.',
        );
        $this->assertSame(AdjustmentStatus::PENDING, $pending->fresh()->status);

        $nov->update(['status' => PeriodStatus::OPEN]);
        app(ApprovalService::class)->approve($pending->approvalRequest->fresh(), $this->manager);

        $dec->update(['status' => PeriodStatus::CLOSED]);
        $this->assertRefused(fn () => $svc->undoMove($pending->fresh(), $this->manager), 'That period is closed.');
    }

    public function test_invalid_and_conflicting_changes_are_refused(): void
    {
        $svc = app(AdjustmentService::class);
        $out = $this->punch('2026-12-02 04:51:00');

        $this->assertRefused(fn () => $svc->movePunch($out, '2026-12-01', $this->manager), 'The previous work day has no earlier punch.');

        $this->punch('2026-12-01 08:00:00');
        $this->assertRefused(fn () => $svc->movePunch($out, '2026-12-02', $this->manager), 'The work date must be the day before the punch date.');

        $automatic = $this->punch('2026-12-02 02:00:00');
        $this->assertRefused(fn () => $svc->movePunch($automatic, '2026-12-01', $this->manager), 'This punch already belongs to the previous work day.');

        $svc->movePunch($out, '2026-12-01', $this->manager);
        $this->assertRefused(fn () => $svc->movePunch($out, '2026-12-01', $this->manager), 'This punch already has a move, void, or change adjustment.');
        $this->assertRefused(fn () => $svc->voidPunch($out, 'Wrong punch recorded', $this->manager), 'This punch has a move to another work day. Undo or cancel the move first.');

        $this->expectException(InvalidPunch::class);
        app(ManualPunchService::class)->delete($out);
    }

    public function test_user_without_adjust_permission_cannot_open_the_dialog(): void
    {
        $user = User::factory()->forCompanies([$this->e->company])->create(['must_change_password' => false]);
        $this->actingAs($user);

        Livewire::test(DayAfterPunches::class)->call('openDialog')->assertForbidden();
    }

    private function assertRefused(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('Expected refusal: '.$message);
        } catch (InvalidAdjustment $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }
}
