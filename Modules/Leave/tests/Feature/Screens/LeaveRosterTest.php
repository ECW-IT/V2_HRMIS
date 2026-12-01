<?php

namespace Modules\Leave\Tests\Feature\Screens;

use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Calendar\Enums\HolidayKind;
use Modules\Calendar\Services\HolidayService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Exports\LeaveRosterExport;
use Modules\Leave\Livewire\LeaveRoster;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LeaveRosterTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(LeaveSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_roster_shows_fd_am_pm_and_leave_count(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $user = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $leave = app(LeaveService::class);
        $leave->request($employment, $type->id, '2026-12-02', LeavePortion::FULL, $user, ['pre_approved' => true]);
        $leave->request($employment, $type->id, '2026-12-03', LeavePortion::MORNING, $user, ['pre_approved' => true]);
        $leave->request($employment, $type->id, '2026-12-04', LeavePortion::EVENING, $user, ['pre_approved' => true]);

        Livewire::test(LeaveRoster::class)
            ->set('month', '2026-12')
            ->assertSee('Leave roster')
            ->assertSee($employment->employee_no)
            ->assertSee($employment->person->name_with_initials)
            ->assertSeeHtml('Emp Code</th>')
            ->assertSeeHtml('Employee</th>')
            ->assertSeeHtml('table-fixed')
            ->assertSeeHtml('w-full')
            ->assertSeeHtml('>1</th>')
            ->assertSeeHtml('>31</th>')
            ->assertSee('F/D')
            ->assertSee('H/D')
            ->assertSee('2');
    }

    public function test_roster_shades_company_holidays(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        app(HolidayService::class)->add($company, '2026-12-25', 'Christmas Day', HolidayKind::MERCANTILE);

        Livewire::test(LeaveRoster::class)
            ->set('month', '2026-12')
            ->assertViewHas('roster', function (array $roster) {
                return ($roster['holidays'][25] ?? null) === 'Christmas Day';
            })
            ->assertSeeHtml('bg-amber-100')
            ->assertSeeHtml('title="Christmas Day"')
            ->assertSee($employment->employee_no);
    }

    public function test_roster_section_filter_limits_employees(): void
    {
        $company = $this->company();
        $inside = $this->profiled('2026-01-01', $company);
        $outside = $this->profiled('2026-01-01', $company);
        $otherSection = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Outside Section',
        ]);
        $outside->currentAssignment()?->update(['org_unit_id' => $otherSection->id]);

        $user = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $leave = app(LeaveService::class);
        $leave->request($inside, $type->id, '2026-12-02', LeavePortion::FULL, $user, ['pre_approved' => true]);
        $leave->request($outside, $type->id, '2026-12-02', LeavePortion::FULL, $user, ['pre_approved' => true]);

        $sectionId = (string) $inside->currentAssignment()?->org_unit_id;

        Livewire::test(LeaveRoster::class)
            ->set('month', '2026-12')
            ->set('orgUnitId', $sectionId)
            ->assertViewHas('roster', function (array $roster) use ($inside, $outside) {
                $numbers = collect($roster['groups'])
                    ->flatMap(fn (array $group) => collect($group['employees'])->pluck('employee_no'));

                return $numbers->contains($inside->employee_no)
                    && ! $numbers->contains($outside->employee_no);
            });
    }

    public function test_roster_downloads_excel(): void
    {
        Excel::fake();

        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $user = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        app(LeaveService::class)->request(
            $employment,
            $type->id,
            '2026-12-02',
            LeavePortion::FULL,
            $user,
            ['pre_approved' => true],
        );

        Livewire::test(LeaveRoster::class)
            ->set('month', '2026-12')
            ->call('downloadExcel');

        Excel::assertDownloaded('leave-roster-2026-12.xlsx', function (LeaveRosterExport $export) use ($employment) {
            $rows = $export->array();
            $flat = collect($rows)->flatten()->map(fn ($v) => (string) $v)->implode(' ');

            return str_contains($flat, $employment->employee_no)
                && str_contains($flat, 'F/D');
        });
    }

    public function test_roster_downloads_pdf(): void
    {
        $company = $this->company();
        $employment = $this->profiled('2026-01-01', $company);
        $user = $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        app(LeaveService::class)->request(
            $employment,
            $type->id,
            '2026-12-02',
            LeavePortion::FULL,
            $user,
            ['pre_approved' => true],
        );

        Livewire::test(LeaveRoster::class)
            ->set('month', '2026-12')
            ->call('downloadPdf')
            ->assertFileDownloaded('leave-roster-2026-12.pdf');
    }

    public function test_roster_route_and_month_navigation(): void
    {
        $company = $this->company();
        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        $this->get(route('leave.roster'))
            ->assertOk()
            ->assertSee('Leave roster')
            ->assertSee('Time & Leave');

        Livewire::test(LeaveRoster::class)
            ->set('month', '2026-12')
            ->assertSee('December 2026')
            ->call('previousMonth')
            ->assertSet('month', '2026-11')
            ->assertSee('November 2026');
    }
}
