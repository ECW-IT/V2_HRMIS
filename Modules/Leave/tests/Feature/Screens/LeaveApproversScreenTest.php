<?php

namespace Modules\Leave\Tests\Feature\Screens;

use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Leave\Livewire\LeaveApproversIndex;
use Modules\Leave\Models\LeaveApprover;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LeaveApproversScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_screen_uses_time_and_leave_module_layout(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-officer', $employment->company);

        $this->get(route('leave.approvers.index'))
            ->assertOk()
            ->assertSee('Time & Leave')
            ->assertSee('Leave approvers');
    }

    public function test_manager_can_create_a_section_mapping(): void
    {
        $employment = $this->profiled('2026-01-01');
        $approver = $this->hired('2026-01-01', $employment->company);
        $section = OrgUnit::factory()->create([
            'company_id' => $employment->company_id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Production',
        ]);
        $this->loginAs('hr-manager', $employment->company);
        CompanyContext::set($employment->company_id);

        Livewire::test(LeaveApproversIndex::class)
            ->call('openCreate')
            ->assertDontSeeHtml('>Company</label>')
            ->assertDontSeeHtml('>Branch</label>')
            ->assertSeeHtml('aria-label="Leave approved by"')
            ->assertSee($approver->employee_no)
            ->assertDontSee('No active employees for the selected company.')
            ->set('scopeType', 'SECTION')
            ->set('orgUnitId', (string) $section->id)
            ->set('approverEmploymentId', (string) $approver->id)
            ->set('effectiveFrom', '2026-12-01')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::test(LeaveApproversIndex::class)
            ->call('openCreate')
            ->set('scopeType', 'EMPLOYEE')
            ->assertSeeHtml('aria-label="Employee"')
            ->assertSeeHtml('role="combobox"')
            ->assertSee($employment->employee_no);

        $this->assertDatabaseHas('leave_approvers', [
            'company_id' => $employment->company_id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $approver->id,
            'status' => 'ACTIVE',
            'location_id' => null,
        ]);
        $this->assertSame(1, LeaveApprover::query()->count());
    }

    public function test_officer_cannot_create_mappings(): void
    {
        $employment = $this->profiled('2026-01-01');
        $this->loginAs('hr-officer', $employment->company);

        Livewire::test(LeaveApproversIndex::class)
            ->call('openCreate')
            ->assertForbidden();
    }
}
