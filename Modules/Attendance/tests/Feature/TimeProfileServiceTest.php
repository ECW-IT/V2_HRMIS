<?php

namespace Modules\Attendance\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Enums\AttendanceMode;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Exceptions\InvalidTimeProfile;
use Modules\Attendance\Models\EmploymentTimeProfile;
use Modules\Attendance\Services\ShiftService;
use Modules\Attendance\Services\TimeProfileService;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Readiness\ReadinessService;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Services\EmployeeCategoryService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class TimeProfileServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private TimeProfileService $svc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->svc = app(TimeProfileService::class);
    }

    public function test_set_and_read_by_date(): void
    {
        $e = $this->hired('2026-01-01');
        $s1 = $this->shift();
        $s2 = $this->shift(['code' => 'S2']);
        $this->svc->set($e, ['effective_from' => '2026-01-01', 'shift_id' => $s1->id, 'ot_mode' => 'EVENING', 'late_deduction' => true]);
        $this->svc->set($e, ['effective_from' => '2026-07-01', 'shift_id' => $s2->id]);

        $june = $this->svc->on($e, '2026-06-30');
        $july = $this->svc->on($e, '2026-07-01');
        $this->assertSame([$s1->id, OtMode::EVENING, true], [$june->shift_id, $june->ot_mode, $june->late_deduction]);
        $this->assertSame([$s2->id, OtMode::EVENING, true], [$july->shift_id, $july->ot_mode, $july->late_deduction]);
        $this->assertSame('2026-06-30', $june->effective_to->toDateString());
        $this->assertNull($this->svc->on($e, '2025-12-31'));
    }

    public function test_setting_the_same_start_date_updates_the_existing_profile(): void
    {
        $e = $this->hired('2026-01-01');
        $shift = $this->shift();
        $this->svc->set($e, [
            'effective_from' => '2026-01-01',
            'shift_id' => $shift->id,
            'ot_mode' => 'EVENING',
            'late_deduction' => false,
        ]);

        $updated = $this->svc->set($e, [
            'effective_from' => '2026-01-01',
            'shift_id' => $shift->id,
            'late_deduction' => true,
        ]);

        $this->assertSame(1, EmploymentTimeProfile::query()->where('employment_id', $e->id)->count());
        $this->assertTrue($updated->late_deduction);
        $this->assertSame($shift->id, $updated->shift_id);
        $this->assertSame(OtMode::EVENING, $updated->ot_mode);
        $this->assertSame('2026-01-01', $updated->effective_from->toDateString());
        $this->assertNull($updated->effective_to);
    }

    public function test_defaults_for_a_first_profile(): void
    {
        $employment = $this->hired('2026-01-01');
        $p = $this->svc->set($employment, ['effective_from' => '2026-01-01', 'shift_id' => $this->shift()->id]);
        $this->assertSame(AttendanceMode::PUNCH, $p->attendance_mode);
        $this->assertNull($p->ot_mode);
        $this->assertNull($p->late_deduction);
        $this->assertNull($p->evening_late);
        $resolved = $this->svc->resolve($employment->fresh(), $p);
        $this->assertSame(OtMode::NONE, $resolved['ot_mode']);
        $this->assertFalse($resolved['late_deduction']);
    }

    public function test_no_punch_mode_switches_off_ot_and_late(): void
    {
        $p = $this->svc->set($this->hired('2026-01-01'), [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
            'attendance_mode' => 'NO_PUNCH',
            'ot_mode' => 'BOTH',
            'late_deduction' => true,
            'evening_late' => true,
        ]);
        $this->assertSame([OtMode::NONE, false, false], [$p->ot_mode, $p->late_deduction, $p->evening_late]);
        $employment = Employment::query()->findOrFail($p->employment_id);
        $resolved = $this->svc->resolve($employment, $p);
        $this->assertFalse($resolved['late_deduction']);
        $this->assertFalse($resolved['evening_late']);
    }

    public function test_evening_late_defaults_to_on_when_null(): void
    {
        $employment = $this->hired('2026-01-01');
        $p = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
            'evening_late' => null,
        ]);
        $this->assertNull($p->evening_late);
        $resolved = $this->svc->resolve($employment->fresh(), $p);
        $this->assertTrue($resolved['evening_late']);
    }

    public function test_first_profile_assigns_category_evening_late_when_omitted(): void
    {
        $category = EmployeeCategory::factory()->create(['evening_late' => false]);
        $employment = $this->hired('2026-01-01');
        $employment->update(['employee_category_id' => $category->id]);

        $profile = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
        ]);

        $this->assertNull($profile->evening_late);
        $this->assertFalse($this->svc->resolve($employment->fresh(), $profile)['evening_late']);
    }

    public function test_profile_before_hire_date_is_refused(): void
    {
        $this->expectException(InvalidTimeProfile::class);
        $this->svc->set($this->hired('2026-06-01'), ['effective_from' => '2026-05-31', 'shift_id' => $this->shift()->id]);
    }

    public function test_profile_in_a_closed_period_is_allowed(): void
    {
        $this->travelTo('2027-01-05');
        $e = $this->hired('2026-01-01');
        $pp = app(PayPeriodService::class);
        $pp->markClosed($pp->ensure($e->company, 2026, 12), null);
        $profile = $this->svc->set($e, ['effective_from' => '2026-12-15', 'shift_id' => $this->shift()->id]);
        $this->assertSame('2026-12-15', $profile->effective_from->toDateString());
    }

    public function test_inactive_shift_is_refused(): void
    {
        $shift = $this->shift();
        app(ShiftService::class)->deactivate($shift);
        $this->expectException(InvalidTimeProfile::class);
        $this->svc->set($this->hired('2026-01-01'), ['effective_from' => '2026-01-01', 'shift_id' => $shift->id]);
    }

    public function test_exit_closes_the_time_profile(): void
    {
        $e = $this->profiled('2026-01-01');
        app(EmploymentService::class)->exit($e, '2026-10-31', ExitReason::RESIGNATION);
        $profile = EmploymentTimeProfile::query()->where('employment_id', $e->id)->sole();
        $this->assertSame('2026-10-31', $profile->effective_to->toDateString());
    }

    public function test_set_many_reports_each_result(): void
    {
        $c = $this->company();
        $a = $this->hired('2026-01-01', $c);
        $b = $this->hired('2026-01-01', $c);
        $exited = $this->hired('2026-01-01', $c);
        app(EmploymentService::class)->exit($exited, '2026-06-01', ExitReason::RESIGNATION);

        $shift = $this->shift();
        $results = $this->svc->setMany(
            [$a->id, $b->id, $exited->id],
            ['effective_from' => '2026-01-01', 'shift_id' => $shift->id],
        );

        $this->assertInstanceOf(EmploymentTimeProfile::class, $results[$a->id]);
        $this->assertInstanceOf(EmploymentTimeProfile::class, $results[$b->id]);
        $this->assertIsString($results[$exited->id]);
        $this->assertStringContainsString('exited', strtolower($results[$exited->id]));
    }

    public function test_hr012_reports_employees_without_a_profile(): void
    {
        $c = $this->company();
        $with = $this->profiled('2026-01-01', $c);
        $without = $this->hired('2026-01-01', $c);
        $codes = fn (Employment $e) => app(ReadinessService::class)->forEmployment($e, '2026-11-01')->pluck('code')->all();
        $this->assertNotContains('HR012', $codes($with));
        $this->assertContains('HR012', $codes($without));
    }

    public function test_explicit_profile_rules_beat_the_category_and_default_uses_it(): void
    {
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

        $shift = $this->shift();
        $employment = $this->hired('2026-01-01');
        $employment->update(['employee_category_id' => $category->id]);

        $default = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $shift->id,
            'ot_mode' => null,
            'late_deduction' => null,
            'evening_late' => null,
            'break_available' => null,
        ]);

        $resolved = $this->svc->resolve($employment->fresh(), $default);
        $this->assertSame(OtMode::MORNING, $resolved['ot_mode']);
        $this->assertTrue($resolved['late_deduction']);
        $this->assertFalse($resolved['evening_late']);
        $this->assertCount(1, $resolved['breaks']);
        $this->assertStringStartsWith('12:00', $resolved['breaks'][0]['start']);

        $explicit = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $shift->id,
            'ot_mode' => 'NONE',
            'late_deduction' => false,
            'evening_late' => true,
            'break_available' => 'NO',
        ]);

        $overridden = $this->svc->resolve($employment->fresh(), $explicit);
        $this->assertSame(OtMode::NONE, $overridden['ot_mode']);
        $this->assertFalse($overridden['late_deduction']);
        $this->assertTrue($overridden['evening_late']);
        $this->assertSame([], $overridden['breaks']);
    }

    public function test_default_breaks_use_the_shift_when_the_category_has_none(): void
    {
        $category = EmployeeCategory::factory()->create();
        $shift = $this->shift();
        $employment = $this->hired('2026-01-01');
        $employment->update(['employee_category_id' => $category->id]);

        $profile = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $shift->id,
            'break_available' => 'YES',
        ]);

        $resolved = $this->svc->resolve($employment->fresh(), $profile);

        $this->assertStringStartsWith('20:00', $resolved['breaks'][0]['start']);
    }

    public function test_category_matching_values_are_stored_as_inherit(): void
    {
        $category = EmployeeCategory::factory()->create([
            'early_ot' => true,
            'evening_ot' => false,
            'late_deduction' => true,
            'evening_late' => false,
        ]);
        $employment = $this->hired('2026-01-01');
        $employment->update(['employee_category_id' => $category->id]);

        $profile = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
            'ot_mode' => 'MORNING',
            'late_deduction' => 'YES',
            'evening_late' => 'NO',
        ]);

        $this->assertNull($profile->ot_mode);
        $this->assertNull($profile->late_deduction);
        $this->assertNull($profile->evening_late);

        $resolved = $this->svc->resolve($employment->fresh(), $profile);
        $this->assertSame(OtMode::MORNING, $resolved['ot_mode']);
        $this->assertTrue($resolved['late_deduction']);
        $this->assertFalse($resolved['evening_late']);
    }

    public function test_individual_override_wins_after_the_category_master_changes(): void
    {
        $category = EmployeeCategory::factory()->create([
            'early_ot' => false,
            'evening_ot' => false,
            'late_deduction' => false,
            'evening_late' => true,
        ]);
        $employment = $this->hired('2026-01-01');
        $employment->update(['employee_category_id' => $category->id]);

        $inherit = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
        ]);
        $this->assertNull($inherit->ot_mode);

        $override = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $inherit->shift_id,
            'ot_mode' => 'EVENING',
            'late_deduction' => 'YES',
        ]);
        $this->assertSame(OtMode::EVENING, $override->ot_mode);
        $this->assertTrue($override->late_deduction);

        app(EmployeeCategoryService::class)->update($category, [
            'early_ot' => true,
            'evening_ot' => true,
            'late_deduction' => false,
            'evening_late' => false,
        ]);

        $resolved = $this->svc->resolve($employment->fresh(), $override->fresh());
        $this->assertSame(OtMode::EVENING, $resolved['ot_mode']);
        $this->assertTrue($resolved['late_deduction']);
        $this->assertFalse($resolved['evening_late']);
    }

    public function test_category_master_change_updates_inherited_rules(): void
    {
        $category = EmployeeCategory::factory()->create([
            'early_ot' => false,
            'evening_ot' => false,
            'late_deduction' => false,
            'evening_late' => true,
        ]);
        $employment = $this->hired('2026-01-01');
        $employment->update(['employee_category_id' => $category->id]);
        $profile = $this->svc->set($employment, [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
        ]);

        app(EmployeeCategoryService::class)->update($category->fresh(), [
            'evening_ot' => true,
            'late_deduction' => true,
            'evening_late' => false,
        ]);

        $resolved = $this->svc->resolve($employment->fresh(), $profile->fresh());
        $this->assertSame(OtMode::EVENING, $resolved['ot_mode']);
        $this->assertTrue($resolved['late_deduction']);
        $this->assertFalse($resolved['evening_late']);
        $this->assertNull($profile->fresh()->ot_mode);
    }
}
