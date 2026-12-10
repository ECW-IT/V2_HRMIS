<?php

namespace Modules\Organisation\Tests\Feature;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Organisation\Livewire\CompaniesIndex;
use Modules\Organisation\Livewire\DesignationsIndex;
use Modules\Organisation\Livewire\EmployeeCategoriesIndex;
use Modules\Organisation\Livewire\LocationsIndex;
use Modules\Organisation\Livewire\OrgTree;
use Modules\Organisation\Livewire\StaffWorkCategoriesIndex;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class OrgEmployeeListModalTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('org.view');
        Permission::findOrCreate('org.manage');
        Permission::findOrCreate('employee.view');
        Permission::findOrCreate('employee.create');
        Role::findOrCreate('super-admin');
    }

    public function test_designations_screen_lists_current_assignment_employees_in_modal(): void
    {
        $company = $this->company();
        $designation = Designation::factory()->create(['name' => 'Clerk']);
        $employment = app(EmploymentService::class)->hire(
            $this->person(['name_with_initials' => 'A. Active']),
            $company,
            $this->emp(['hire_date' => '2026-01-01']),
            $this->asg($company, ['designation_id' => $designation->id]),
        );

        $exitedDesignation = Designation::factory()->create(['name' => 'Former role']);
        $exited = app(EmploymentService::class)->hire(
            $this->person(['name_with_initials' => 'E. Exited']),
            $company,
            $this->emp(['hire_date' => '2026-01-01']),
            $this->asg($company, ['designation_id' => $exitedDesignation->id]),
        );
        app(EmploymentService::class)->exit($exited, '2026-06-30', ExitReason::RESIGNATION);

        $user = User::factory()->allCompanies()->withPermissions('org.view')->create([
            'must_change_password' => false,
        ]);
        $this->actingAs($user);
        CompanyContext::set($company->id);

        Livewire::actingAs($user)
            ->test(DesignationsIndex::class)
            ->assertSee('1', false)
            ->call('openEmployees', $designation->id)
            ->assertSet('showEmployeesModal', true)
            ->assertSee($employment->employee_no)
            ->assertSee('A. Active')
            ->assertSee(route('employees.show', $employment), false)
            ->assertDontSee($exited->employee_no)
            ->assertDontSee('E. Exited');

        Livewire::actingAs($user)
            ->test(DesignationsIndex::class)
            ->call('openEmployees', $exitedDesignation->id)
            ->assertSet('showEmployeesModal', true)
            ->assertSee('No active employees.')
            ->assertDontSee($exited->employee_no);
    }

    public function test_employee_categories_screen_lists_non_exited_employees_in_modal(): void
    {
        $company = $this->company();
        $category = EmployeeCategory::factory()->create(['name' => 'Factory grade']);
        $employment = app(EmploymentService::class)->hire(
            $this->person(['name_with_initials' => 'C. Category']),
            $company,
            $this->emp([
                'hire_date' => '2026-01-01',
                'employee_category_id' => $category->id,
            ]),
            $this->asg($company),
        );

        $otherCategory = EmployeeCategory::factory()->create(['name' => 'Other grade']);
        $exited = app(EmploymentService::class)->hire(
            $this->person(['name_with_initials' => 'X. Gone']),
            $company,
            $this->emp([
                'hire_date' => '2026-01-01',
                'employee_category_id' => $otherCategory->id,
            ]),
            $this->asg($company),
        );
        app(EmploymentService::class)->exit($exited, '2026-06-30', ExitReason::RESIGNATION);

        $user = User::factory()->allCompanies()->withPermissions('org.view')->create([
            'must_change_password' => false,
        ]);
        $this->actingAs($user);
        CompanyContext::set($company->id);

        Livewire::actingAs($user)
            ->test(EmployeeCategoriesIndex::class)
            ->call('openEmployees', $category->id)
            ->assertSet('showEmployeesModal', true)
            ->assertSee($employment->employee_no)
            ->assertSee('C. Category')
            ->assertSee(route('employees.show', $employment), false)
            ->assertDontSee($exited->employee_no);
    }

    public function test_locations_org_tree_staff_work_and_companies_open_employee_modals(): void
    {
        $company = $this->company(['name' => 'East Coast']);
        $location = Location::factory()->create(['name' => 'Main site']);
        $orgUnit = OrgUnit::factory()->create(['company_id' => $company->id, 'code' => 'PROD', 'name' => 'Production']);
        $staffCategory = StaffWorkCategory::factory()->create(['name' => 'Office Staff']);
        $employment = app(EmploymentService::class)->hire(
            $this->person(['name_with_initials' => 'M. Multi']),
            $company,
            $this->emp([
                'hire_date' => '2026-01-01',
                'staff_work_category_id' => $staffCategory->id,
            ]),
            $this->asg($company, [
                'location_id' => $location->id,
                'org_unit_id' => $orgUnit->id,
            ]),
        );

        $user = User::factory()->allCompanies()->withPermissions('org.view')->create([
            'must_change_password' => false,
        ]);
        $user->assignRole('super-admin');
        $this->actingAs($user);
        CompanyContext::set($company->id);

        Livewire::actingAs($user)
            ->test(LocationsIndex::class)
            ->call('openEmployees', $location->id)
            ->assertSee($employment->employee_no)
            ->assertSee(route('employees.show', $employment), false);

        Livewire::actingAs($user)
            ->test(OrgTree::class)
            ->call('openEmployees', $orgUnit->id)
            ->assertSee($employment->employee_no)
            ->assertSee(route('employees.show', $employment), false);

        Livewire::actingAs($user)
            ->test(StaffWorkCategoriesIndex::class)
            ->call('openEmployees', $staffCategory->id)
            ->assertSee($employment->employee_no)
            ->assertSee(route('employees.show', $employment), false);

        Livewire::actingAs($user)
            ->test(CompaniesIndex::class)
            ->call('openEmployees', $company->id)
            ->assertSee($employment->employee_no)
            ->assertSee('M. Multi')
            ->assertSee(route('employees.show', $employment), false);
    }
}
