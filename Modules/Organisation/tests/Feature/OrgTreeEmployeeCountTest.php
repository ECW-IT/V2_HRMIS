<?php

namespace Modules\Organisation\Tests\Feature;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Livewire\OrgTree;
use Modules\Organisation\Models\OrgUnit;
use Spatie\Permission\Models\Permission;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class OrgTreeEmployeeCountTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_unit_counts_and_employee_list_include_current_employees_of_child_units(): void
    {
        Permission::findOrCreate('org.view');

        $company = $this->company();
        $department = OrgUnit::factory()->create(['company_id' => $company->id, 'code' => 'DEPTA', 'name' => 'Department A']);
        $section = OrgUnit::factory()->create(['company_id' => $company->id, 'parent_id' => $department->id, 'type' => OrgUnitType::SECTION, 'code' => 'SECA', 'name' => 'Section A']);
        $subsection = OrgUnit::factory()->create(['company_id' => $company->id, 'parent_id' => $section->id, 'type' => OrgUnitType::SUBSECTION, 'code' => 'SUBA', 'name' => 'Subsection A']);
        $other = OrgUnit::factory()->create(['company_id' => $company->id, 'code' => 'DEPTB', 'name' => 'Department B']);
        $empty = OrgUnit::factory()->create(['company_id' => $company->id, 'code' => 'EMPTY', 'name' => 'Empty department']);

        $hire = fn (OrgUnit $unit): Employment => app(EmploymentService::class)->hire(
            $this->person(),
            $company,
            $this->emp(['hire_date' => '2026-01-01']),
            $this->asg($company, ['org_unit_id' => $unit->id]),
        );

        $direct = $hire($department);
        $inSection = $hire($section);
        $inSubsection = $hire($subsection);
        $inOther = $hire($other);

        $exited = $hire($subsection);
        app(EmploymentService::class)->exit($exited, '2026-06-30', ExitReason::RESIGNATION);

        $ended = $hire($subsection);
        $ended->assignments()->update(['effective_to' => '2026-06-30']);

        $future = $hire($subsection);
        $future->assignments()->update(['effective_from' => now()->addYear()->toDateString()]);

        $user = User::factory()->allCompanies()->withPermissions('org.view')->create(['must_change_password' => false]);
        $this->actingAs($user);
        CompanyContext::set($company->id);

        $component = Livewire::actingAs($user)
            ->test(OrgTree::class)
            ->call('toggleExpanded', $department->id)
            ->call('toggleExpanded', $section->id);

        $counts = fn (): array => collect($component->viewData('tree'))
            ->mapWithKeys(fn (array $row) => [$row['unit']->id => (int) $row['unit']->employees_count])
            ->all();

        $expected = [
            $department->id => 3,
            $section->id => 2,
            $subsection->id => 1,
            $other->id => 1,
            $empty->id => 0,
        ];
        $this->assertEquals($expected, array_intersect_key($counts(), $expected));

        $component->set('search', 'DEPTA');
        $this->assertSame(3, $counts()[$department->id]);

        $component->set('search', 'SUBA');
        $this->assertSame(3, $counts()[$department->id]);
        $this->assertSame(2, $counts()[$section->id]);
        $this->assertSame(1, $counts()[$subsection->id]);

        $component->call('openEmployees', $department->id);
        $this->assertEqualsCanonicalizing(
            [$direct->id, $inSection->id, $inSubsection->id],
            array_column($component->get('employeesModalRows'), 'id'),
        );

        $component->call('openEmployees', $subsection->id);
        $this->assertSame([$inSubsection->id], array_column($component->get('employeesModalRows'), 'id'));

        $component->call('openEmployees', $empty->id);
        $this->assertSame([], $component->get('employeesModalRows'));

        $component->call('openEmployees', $other->id);
        $this->assertSame([$inOther->id], array_column($component->get('employeesModalRows'), 'id'));
    }
}
