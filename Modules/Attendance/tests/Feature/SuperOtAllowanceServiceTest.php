<?php

namespace Modules\Attendance\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Enums\SuperOtStatus;
use Modules\Attendance\Exceptions\InvalidSuperOtAllowance;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Services\SuperOtAllowanceService;
use Modules\Attendance\Services\TimecardService;
use Tests\Support\HrFixtures;
use Tests\Support\PeriodSummaryHelpers;
use Tests\TestCase;

class SuperOtAllowanceServiceTest extends TestCase
{
    use HrFixtures;
    use PeriodSummaryHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
    }

    public function test_missing_or_inactive_allowance_does_not_cover_a_date(): void
    {
        $company = $this->company();
        $svc = app(SuperOtAllowanceService::class);

        $this->assertFalse($svc->covers($company, '2026-12-01'));

        $svc->save($company, '2026-12-01', '2026-12-31', false);

        $this->assertFalse($svc->covers($company, '2026-12-01'));
    }

    public function test_active_allowance_covers_only_dates_inside_the_range(): void
    {
        $company = $this->company();
        $svc = app(SuperOtAllowanceService::class);
        $svc->save($company, '2026-12-01', '2026-12-15', true);

        $this->assertFalse($svc->covers($company, '2026-11-30'));
        $this->assertTrue($svc->covers($company, '2026-12-01'));
        $this->assertTrue($svc->covers($company, '2026-12-15'));
        $this->assertFalse($svc->covers($company, '2026-12-16'));
    }

    public function test_blank_effective_to_stays_open(): void
    {
        $company = $this->company();
        $svc = app(SuperOtAllowanceService::class);
        $svc->save($company, '2026-12-01', null, true);

        $this->assertTrue($svc->covers($company, '2026-12-01'));
        $this->assertTrue($svc->covers($company, '2026-12-31'));
    }

    public function test_active_allowance_requires_effective_from(): void
    {
        $this->expectException(InvalidSuperOtAllowance::class);
        app(SuperOtAllowanceService::class)->save($this->company(), null, '2026-12-31', true);
    }

    public function test_effective_to_cannot_be_before_effective_from(): void
    {
        $this->expectException(InvalidSuperOtAllowance::class);
        app(SuperOtAllowanceService::class)->save($this->company(), '2026-12-15', '2026-12-01', true);
    }

    public function test_timecard_stores_super_ot_only_when_the_allowance_covers_the_date(): void
    {
        $company = $this->company();
        $shift = $this->shift(['breaks' => []]);
        $employment = $this->profiled('2026-01-01', $company, ['ot_mode' => 'EVENING', 'shift_id' => $shift->id]);
        Punch::factory()->create(['employment_id' => $employment->id, 'resolution' => PunchResolution::RESOLVED, 'punched_at' => '2026-12-01 08:00:00']);
        Punch::factory()->create(['employment_id' => $employment->id, 'resolution' => PunchResolution::RESOLVED, 'punched_at' => '2026-12-01 17:00:00']);
        Punch::factory()->create(['employment_id' => $employment->id, 'resolution' => PunchResolution::RESOLVED, 'punched_at' => '2026-12-01 18:00:00']);
        Punch::factory()->create(['employment_id' => $employment->id, 'resolution' => PunchResolution::RESOLVED, 'punched_at' => '2026-12-01 20:30:00']);

        $without = app(TimecardService::class)->compute($employment, '2026-12-01');
        $this->assertSame(0, (int) $without->super_ot_minutes);
        $this->assertNull($without->super_ot_status);
        $this->assertNull($without->super_ot_from);
        $this->assertNull($without->super_ot_to);
        $this->assertGreaterThan(0, (int) $without->ot_evening_minutes);

        app(SuperOtAllowanceService::class)->save($company, '2026-12-01', '2026-12-31', true);

        $card = Timecard::query()->where('employment_id', $employment->id)->whereDate('work_date', '2026-12-01')->firstOrFail();
        $this->assertSame(150, (int) $card->super_ot_minutes);
        $this->assertSame(SuperOtStatus::COMPLETE, $card->super_ot_status);
    }

    public function test_period_summary_includes_super_ot_only_for_covered_dates(): void
    {
        $shift = $this->shift(['breaks' => []]);
        $employment = $this->profiled('2026-01-01', profile: ['ot_mode' => 'EVENING', 'shift_id' => $shift->id]);
        app(SuperOtAllowanceService::class)->save($employment->company, '2026-12-01', '2026-12-01', true);
        $this->work($employment, [
            '2026-12-01' => ['08:00', '17:00', '18:00', '20:30'],
            '2026-12-02' => ['08:00', '17:00', '18:00', '20:30'],
        ]);

        $this->assertSame(150, $this->fig($employment)->superOtMinutes);
    }
}
