<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Payroll\Database\Seeders\PayRuleSeeder;
use Modules\Payroll\Enums\ExtraDayMethod;
use Modules\Payroll\Livewire\HowCalculatedIndex;
use Modules\Payroll\Services\PayRuleService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class HowCalculatedScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_screen_needs_payroll_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest)
            ->get(route('payroll.how-calculated'))
            ->assertForbidden();
    }

    public function test_shows_shared_formulas_and_category_sections(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayRuleSeeder::class);
        $company = $this->company();
        $this->seed(PayRuleSeeder::class);

        $category = EmployeeCategory::factory()->create(['code' => 'HCAT', 'name' => 'How calc category']);
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        app(PayRuleService::class)->setExtraDayMethod($category, ExtraDayMethod::DAILY, '2026-01-01');

        Livewire::test(HowCalculatedIndex::class)
            ->assertSee('How calculated')
            ->assertSee('basic salary × working days ÷ expected days = net basic salary')
            ->assertSee('45000.00 × 24.00 ÷ 25.0 = 43200.00')
            ->assertSee('EPF employee % × EPF base = EPF employee')
            ->assertSee('8.00% × 43200.00 = 3456.00')
            ->assertSee('HCAT')
            ->assertSee('DAILY')
            ->assertSee('basic salary × OT multiplier × extra days ÷ expected days = extra day pay');
    }

    public function test_editable_examples_recalculate_formulas(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayRuleSeeder::class);
        $company = $this->company();
        $this->seed(PayRuleSeeder::class);

        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(HowCalculatedIndex::class)
            ->set('basicSalary', '50000.00')
            ->set('workingDays', '20.00')
            ->set('expectedDays', '25.0')
            ->assertSee('50000.00 × 20.00 ÷ 25.0 = 40000.00')
            ->assertSee('8.00% × 40000.00 = 3200.00');
    }
}
