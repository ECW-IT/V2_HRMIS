<?php

namespace Modules\Payroll\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Database\Seeders\StaffWorkCategorySeeder;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Database\Seeders\PayGroupSeeder;
use Modules\Payroll\Database\Seeders\PayRuleSeeder;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Services\ExtraDayPayGroupResolver;
use Modules\Payroll\Services\PayRuleService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class ExtraDayPayGroupResolverTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PayGroupSeeder::class);
        $this->seed(StaffWorkCategorySeeder::class);
    }

    public function test_executive_with_shop_and_office_regulations_uses_executive(): void
    {
        $employment = $this->employmentWith(5, 'SHO');

        $resolved = app(ExtraDayPayGroupResolver::class)->tryResolve($employment);

        $this->assertSame('EXECUTIVE', $resolved?->code);
    }

    public function test_director_uses_executive(): void
    {
        $employment = $this->employmentWith(1, 'WBO');

        $resolved = app(ExtraDayPayGroupResolver::class)->tryResolve($employment);

        $this->assertSame('EXECUTIVE', $resolved?->code);
    }

    public function test_worker_extra_day_follows_category_pay_group_not_regulation(): void
    {
        $wages = PayGroup::query()->where('code', 'WAGES_BOARD')->sole();
        $employment = $this->employmentWith(8, 'SHO', $wages->id);

        $resolved = app(ExtraDayPayGroupResolver::class)->tryResolve($employment);

        $this->assertSame('WAGES_BOARD', $resolved?->code);
    }

    public function test_worker_with_shop_category_pay_group_uses_shop_office(): void
    {
        $shop = PayGroup::query()->where('code', 'SHOP_OFFICE')->sole();
        $employment = $this->employmentWith(8, 'WBO', $shop->id);

        $resolved = app(ExtraDayPayGroupResolver::class)->tryResolve($employment);

        $this->assertSame('SHOP_OFFICE', $resolved?->code);
    }

    public function test_missing_category_pay_group_falls_back_to_employment_pay_group(): void
    {
        $wages = PayGroup::query()->where('code', 'WAGES_BOARD')->sole();
        $employment = $this->employmentWith(8, 'SHO');
        $employment->update(['pay_group_id' => $wages->id]);

        $resolved = app(ExtraDayPayGroupResolver::class)->tryResolve($employment->fresh());

        $this->assertSame('WAGES_BOARD', $resolved?->code);
    }

    public function test_worker_without_a_category_or_employment_pay_group_resolves_nothing(): void
    {
        $employment = $this->employmentWith(8, 'WBO');

        $this->assertNull(app(ExtraDayPayGroupResolver::class)->tryResolve($employment));
    }

    public function test_rules_for_employment_use_regulation_for_ot_and_category_pay_group_for_extra_days(): void
    {
        $wages = PayGroup::query()->where('code', 'WAGES_BOARD')->sole();
        $employment = $this->employmentWith(8, 'SHO', $wages->id);
        $this->seed(PayRuleSeeder::class);

        $rules = app(PayRuleService::class)->rulesForEmployment(
            $employment->company,
            $employment,
            '2026-12-31',
        );

        $this->assertTrue($rules->usePayGroup);
        $this->assertTrue($rules->useExtraDayPayGroup);
        $this->assertSame(240, $rules->otHoursDivisor);
        $this->assertSame(26, $rules->extraDayDivisor);
        $this->assertTrue($rules->extraDayEpfLiable);
        $this->assertNull($rules->bonusPackageLimit);
    }

    private function employmentWith(int $level, string $regulationCode, ?int $categoryPayGroupId = null): Employment
    {
        $employment = $this->hired();
        $category = EmployeeCategory::factory()->create([
            'level' => $level,
            'pay_group_id' => $categoryPayGroupId,
        ]);
        $staff = StaffWorkCategory::query()->where('code', $regulationCode)->sole();
        $employment->update([
            'employee_category_id' => $category->id,
            'staff_work_category_id' => $staff->id,
            'pay_group_id' => null,
        ]);

        return $employment->fresh();
    }
}
