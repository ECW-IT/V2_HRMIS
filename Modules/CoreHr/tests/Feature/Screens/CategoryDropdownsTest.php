<?php

namespace Modules\CoreHr\Tests\Feature\Screens;

use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\CoreHr\Livewire\EmployeesIndex;
use Modules\CoreHr\Livewire\HireWizard;
use Modules\CoreHr\Livewire\Tabs\EditEmploymentStep;
use Modules\CoreHr\Livewire\Tabs\Summary;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\StaffWorkCategory;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class CategoryDropdownsTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private Employment $employment;

    protected function setUp(): void
    {
        parent::setUp();

        $company = $this->company();
        $this->employment = $this->hired('2026-01-01', $company);
        EmployeeCategory::factory()->create(['name' => 'Alpha Grade', 'level' => 2, 'is_active' => true]);
        EmployeeCategory::factory()->create(['name' => 'Zulu Grade', 'level' => 1, 'is_active' => true]);
        StaffWorkCategory::factory()->create(['code' => 'ZREG', 'name' => 'Field Regulation', 'is_active' => true]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);
    }

    public function test_category_dropdowns_follow_level_order(): void
    {
        foreach ($this->categoryScreens() as $screen) {
            $screen->assertSeeInOrder(['Zulu Grade', 'Alpha Grade']);
        }
    }

    public function test_regulation_dropdowns_show_the_name_only(): void
    {
        $screens = [
            ...array_slice($this->categoryScreens(), 1),
            Livewire::test(Summary::class, ['employment' => $this->employment]),
        ];

        foreach ($screens as $screen) {
            $screen->assertSeeHtml('>Field Regulation</option>')
                ->assertDontSeeHtml('Field Regulation (ZREG)');
        }
    }

    /** @return list<Testable> */
    private function categoryScreens(): array
    {
        return [
            Livewire::test(EmployeesIndex::class),
            Livewire::test(HireWizard::class),
            Livewire::test(EditEmploymentStep::class, ['employment' => $this->employment]),
            Livewire::test(EditEmploymentStep::class, [
                'employment' => $this->employment,
                'unifiedApprovalSave' => true,
                'profileSheet' => true,
            ]),
        ];
    }
}
