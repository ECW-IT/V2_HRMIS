<?php

namespace Modules\Attendance\Tests\Feature\Screens;

use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Enums\AttendanceMode;
use Modules\Attendance\Exports\PeriodSummaryColumns;
use Modules\Attendance\Exports\PeriodSummaryExport;
use Modules\Attendance\Livewire\PeriodSummary;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Attendance\Services\PeriodCloseService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Tests\Support\HrFixtures;
use Tests\Support\PeriodSummaryHelpers;
use Tests\TestCase;

class PeriodSummaryScreenTest extends TestCase
{
    use HrFixtures;
    use PeriodSummaryHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LeaveSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_open_period_shows_live_figures_with_a_banner(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $employment = $this->profiled('2026-01-01');
        $this->dec($employment);
        $this->fullDays($employment, '2026-12-01', 1);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(PeriodSummary::class)
            ->assertSee('Not closed — figures can still change.')
            ->assertSee('Late minutes')
            ->assertSee('OT hours')
            ->assertSee('Paid days')
            ->assertDontSee('Full days')
            ->assertDontSee('Approved late minutes')
            ->assertSee('summary-scroll')
            ->assertSee('1.00');
    }

    public function test_closed_period_shows_the_stored_version(): void
    {
        Carbon::setTestNow('2027-01-05 09:00:00');
        $employment = $this->profiled('2026-01-01', null, ['attendance_mode' => AttendanceMode::NO_PUNCH]);
        $period = $this->dec($employment);
        $user = $this->loginAs('hr-manager', $employment->company);
        app(PeriodCloseService::class)->close($period, $user);

        Livewire::test(PeriodSummary::class)
            ->assertDontSee('Not closed — figures can still change.')
            ->assertSee('25.00');
    }

    public function test_closed_period_shows_live_figures_after_attendance_changes(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $employment = $this->profiled('2026-01-01');
        $this->fullDays($employment, '2026-12-01', 2);
        $period = $this->dec($employment);
        $user = $this->loginAs('hr-manager', $employment->company);
        Carbon::setTestNow('2027-01-05 09:00:00');
        app(PeriodCloseService::class)->close($period->fresh(), $user);

        Livewire::test(PeriodSummary::class)
            ->assertSee('2.00');

        Carbon::setTestNow('2027-01-06 09:00:00');
        $this->fullDays($employment, '2026-12-01', 1);

        Livewire::test(PeriodSummary::class)
            ->assertSee('1.00');
    }

    public function test_override_is_highlighted(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $employment = $this->profiled('2026-01-01');
        $this->dec($employment);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(PeriodSummary::class)
            ->call('openOverride', $employment->id)
            ->set('overrideValue', '1.25')
            ->set('overrideReason', 'Agreed with the manager')
            ->call('saveOverride')
            ->assertSee('1.25')
            ->assertSee('Was 25.00')
            ->assertSeeHtml('bg-amber-100');
    }

    public function test_export_has_the_same_columns_as_the_screen(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $employment = $this->profiled('2026-01-01');
        $this->dec($employment);
        $this->loginAs('hr-manager', $employment->company);
        Excel::fake();

        $component = Livewire::test(PeriodSummary::class)->call('export');
        foreach (PeriodSummaryColumns::headings() as $heading) {
            $component->assertSee($heading);
        }
        $component->assertDontSee('Mode')
            ->assertDontSee('Employed days')
            ->assertDontSee('Expected working days')
            ->assertDontSee('Full days')
            ->assertDontSee('Half days')
            ->assertDontSee('Short days')
            ->assertDontSee('Short leave')
            ->assertDontSee('Unpaid leave')
            ->assertDontSee('Approved late minutes')
            ->assertDontSee('Double OT hours')
            ->assertDontSee('Leave details');
        $component->assertSee('Total');

        Excel::assertDownloaded('period-summary.xlsx', function (PeriodSummaryExport $export) {
            $rows = $export->array();

            return $export->headings() === PeriodSummaryColumns::headings()
                && ($rows[array_key_last($rows)][0] ?? null) === 'Total';
        });
    }

    public function test_period_summary_displays_leave_type_and_count_and_credits_present_leaves(): void
    {
        Carbon::setTestNow('2026-12-20 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $employment = $this->profiled('2026-01-01');
        $this->dec($employment);
        $this->fullDays($employment, '2026-12-01', 22);
        $this->leave($employment, 'MED', ['2026-12-23', '2026-12-24']);
        $this->leave($employment, 'COMP', ['2026-12-26']);
        $this->loginAs('hr-manager', $employment->company);

        Livewire::test(PeriodSummary::class)
            ->assertDontSee('Leave details')
            ->assertSee('3.00')
            ->assertSee('25.00');
    }

    public function test_open_period_with_prior_stored_snapshot_still_shows_live_medical_leave_counts(): void
    {
        Carbon::setTestNow('2026-12-20 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $employment = $this->profiled('2026-01-01');
        $period = $this->dec($employment);
        $this->fullDays($employment, '2026-12-01', 10);
        $user = $this->loginAs('hr-manager', $employment->company);

        // Simulate a prior stored snapshot (e.g. period was closed and reopened) before Medical leave was added.
        PeriodTimeSummary::query()->create([
            'company_id' => $employment->company_id,
            'pay_period_id' => $period->id,
            'employment_id' => $employment->id,
            'version' => 1,
            'employee_category_id' => $employment->employee_category_id,
            'attendance_mode' => AttendanceMode::PUNCH,
            'employed_days' => 31,
            'expected_days' => 25,
            'worked_days' => 10,
            'full_days' => 10,
            'half_days' => 0,
            'short_days' => 0,
            'short_leave_count' => 0,
            'paid_leave_days' => 0,
            'unpaid_leave_days' => 0,
            'credited_days' => 10,
            'extra_days' => 0,
            'nopay_days' => 15,
            'late_minutes_total' => 0,
            'late_minutes_chargeable' => 0,
            'ot_normal_minutes' => 0,
            'ot_double_minutes' => 0,
            'has_override' => false,
            'computed_at' => now(),
            'computed_by' => $user->id,
        ]);

        $this->leave($employment, 'MED', ['2026-12-18']);

        Livewire::test(PeriodSummary::class)
            ->assertDontSee('Medical leave: 1')
            ->assertSee('1.00')
            ->assertSee('11.00');
    }

    public function test_search_matches_employee_number_name_and_calling_name(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $first = $this->profiled('2026-01-01');
        $second = $this->profiled('2026-01-01', $first->company);
        $this->dec($first);
        $first->person->update([
            'full_name' => 'Nimal Perera',
            'name_with_initials' => 'N. Perera',
            'calling_name' => 'Nimal',
        ]);
        $second->person->update([
            'full_name' => 'Kamal Silva',
            'name_with_initials' => 'K. Silva',
            'calling_name' => 'Kamal',
        ]);
        $this->loginAs('hr-manager', $first->company);

        Livewire::test(PeriodSummary::class)
            ->assertSee('Employee no., name, or calling name')
            ->set('search', $first->employee_no)
            ->assertSee($first->employee_no)
            ->assertDontSee($second->employee_no)
            ->set('search', 'Perera')
            ->assertSee('Nimal')
            ->assertDontSee('Kamal')
            ->set('search', 'Kamal')
            ->assertSee('Kamal')
            ->assertDontSee('Nimal');
    }
}
