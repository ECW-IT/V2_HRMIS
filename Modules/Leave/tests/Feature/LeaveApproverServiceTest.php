<?php

namespace Modules\Leave\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Leave\Enums\LeaveApproverStatus;
use Modules\Leave\Exceptions\InvalidLeaveApprover;
use Modules\Leave\Models\LeaveApprover;
use Modules\Leave\Services\LeaveApproverService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LeaveApproverServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private LeaveApproverService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->svc = app(LeaveApproverService::class);
    }

    public function test_employee_wise_mapping_beats_section_wise(): void
    {
        $c = $this->company();
        $sectionApprover = $this->hired('2026-01-01', $c);
        $employeeApprover = $this->hired('2026-01-01', $c);
        $e = $this->profiled('2026-01-01', $c);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Production',
        ]);
        $e->currentAssignment()?->update(['org_unit_id' => $section->id]);

        $hr = User::factory()->forCompanies([$c])->withRole('hr-manager')->create(['must_change_password' => false]);
        $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $sectionApprover->id,
            'effective_from' => '2026-01-01',
        ], $hr);
        $this->svc->create([
            'company_id' => $c->id,
            'employment_id' => $e->id,
            'approver_employment_id' => $employeeApprover->id,
            'effective_from' => '2026-01-01',
        ], $hr);

        $resolved = $this->svc->resolve($e, '2026-12-10');
        $this->assertSame($employeeApprover->id, $resolved?->id);
    }

    public function test_section_wise_mapping_is_used_when_no_employee_mapping(): void
    {
        $c = $this->company();
        $approver = $this->hired('2026-01-01', $c);
        $e = $this->profiled('2026-01-01', $c);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Cutting',
        ]);
        $e->currentAssignment()?->update(['org_unit_id' => $section->id]);
        $hr = User::factory()->forCompanies([$c])->withRole('hr-manager')->create(['must_change_password' => false]);

        $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $approver->id,
            'effective_from' => '2026-01-01',
        ], $hr);

        $this->assertSame($approver->id, $this->svc->resolve($e, '2026-12-10')?->id);
    }

    public function test_department_assignment_uses_child_section_mapping(): void
    {
        $c = $this->company();
        $approver = $this->hired('2026-01-01', $c);
        $e = $this->profiled('2026-01-01', $c);
        $department = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'Information Technology',
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SECTION,
            'parent_id' => $department->id,
            'name' => 'IT',
        ]);
        $e->currentAssignment()?->update(['org_unit_id' => $department->id]);
        $hr = User::factory()->forCompanies([$c])->withRole('hr-manager')->create(['must_change_password' => false]);

        $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $approver->id,
            'effective_from' => '2026-01-01',
        ], $hr);

        $this->assertSame($approver->id, $this->svc->resolve($e, '2026-12-10')?->id);
    }

    public function test_section_assignment_falls_back_to_parent_department_mapping(): void
    {
        $c = $this->company();
        $approver = $this->hired('2026-01-01', $c);
        $e = $this->profiled('2026-01-01', $c);
        $department = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'Human Resources',
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SECTION,
            'parent_id' => $department->id,
            'name' => 'HR Ops',
        ]);
        $e->currentAssignment()?->update(['org_unit_id' => $section->id]);
        $hr = User::factory()->forCompanies([$c])->withRole('hr-manager')->create(['must_change_password' => false]);

        $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $department->id,
            'approver_employment_id' => $approver->id,
            'effective_from' => '2026-01-01',
        ], $hr);

        $this->assertSame($approver->id, $this->svc->resolve($e, '2026-12-10')?->id);
    }

    public function test_inactive_and_expired_mappings_are_ignored(): void
    {
        $c = $this->company();
        $approver = $this->hired('2026-01-01', $c);
        $e = $this->profiled('2026-01-01', $c);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SECTION,
        ]);
        $e->currentAssignment()?->update(['org_unit_id' => $section->id]);
        $hr = User::factory()->forCompanies([$c])->withRole('hr-manager')->create(['must_change_password' => false]);

        $row = $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $approver->id,
            'effective_from' => '2026-01-01',
        ], $hr);
        $this->svc->end($row, '2026-11-30', $hr);

        $this->assertNull($this->svc->resolve($e, '2026-12-10'));
    }

    public function test_location_specific_mapping_beats_any_branch(): void
    {
        $c = $this->company();
        $anyApprover = $this->hired('2026-01-01', $c);
        $branchApprover = $this->hired('2026-01-01', $c);
        $e = $this->profiled('2026-01-01', $c);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SECTION,
        ]);
        $locationId = $e->currentAssignment()?->location_id;
        $e->currentAssignment()?->update(['org_unit_id' => $section->id]);
        $hr = User::factory()->forCompanies([$c])->withRole('hr-manager')->create(['must_change_password' => false]);

        $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $anyApprover->id,
            'location_id' => null,
            'effective_from' => '2026-01-01',
        ], $hr);
        $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $branchApprover->id,
            'location_id' => $locationId,
            'effective_from' => '2026-01-01',
        ], $hr);

        $this->assertSame($branchApprover->id, $this->svc->resolve($e, '2026-12-10')?->id);
    }

    public function test_create_closes_the_previous_open_row(): void
    {
        $c = $this->company();
        $first = $this->hired('2026-01-01', $c);
        $second = $this->hired('2026-01-01', $c);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::SECTION,
        ]);
        $hr = User::factory()->forCompanies([$c])->withRole('hr-manager')->create(['must_change_password' => false]);

        $old = $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $first->id,
            'effective_from' => '2026-01-01',
        ], $hr);
        $this->svc->create([
            'company_id' => $c->id,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $second->id,
            'effective_from' => '2026-12-01',
        ], $hr);

        $this->assertSame('2026-11-30', $old->fresh()->effective_to?->toDateString());
        $this->assertSame(LeaveApproverStatus::INACTIVE, $old->fresh()->status);
        $this->assertSame(2, LeaveApprover::query()->count());
    }

    public function test_create_refuses_self_approver_for_employee_scope(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        $hr = User::factory()->forCompanies([$c])->withRole('hr-manager')->create(['must_change_password' => false]);

        $this->expectException(InvalidLeaveApprover::class);
        $this->svc->create([
            'company_id' => $c->id,
            'employment_id' => $e->id,
            'approver_employment_id' => $e->id,
            'effective_from' => '2026-01-01',
        ], $hr);
    }
}
