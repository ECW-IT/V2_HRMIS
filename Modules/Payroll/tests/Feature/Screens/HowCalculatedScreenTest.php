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
            ->assertSee('45000.00 × 24.00 ÷ 25.0 = 43200.00')
            ->assertSee('on EPF base 43200.00')
            ->assertSee('HCAT')
            ->assertSee('DAILY');
    }
}
