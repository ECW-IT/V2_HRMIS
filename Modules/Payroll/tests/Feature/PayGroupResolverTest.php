<?php

namespace Modules\Payroll\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Organisation\Database\Seeders\StaffWorkCategorySeeder;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Database\Seeders\PayGroupSeeder;
use Modules\Payroll\Exceptions\PayGroupMissing;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Services\PayGroupResolver;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class PayGroupResolverTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PayGroupSeeder::class);
        $this->seed(StaffWorkCategorySeeder::class);
    }

    public function test_shop_and_office_regulation_resolves_shop_office(): void
    {
        $employment = $this->employmentWithRegulation('SHO');

        $resolved = app(PayGroupResolver::class)->resolve($employment, '2026-12-31');

        $this->assertSame('SHOP_OFFICE', $resolved->code);
    }

    public function test_office_staff_regulation_resolves_shop_office(): void
    {
        $employment = $this->employmentWithRegulation('OFF');

        $resolved = app(PayGroupResolver::class)->resolve($employment, '2026-12-31');

        $this->assertSame('SHOP_OFFICE', $resolved->code);
    }

    public function test_wages_board_regulation_resolves_wages_board(): void
    {
        $employment = $this->employmentWithRegulation('WBO');

        $resolved = app(PayGroupResolver::class)->resolve($employment, '2026-12-31');

        $this->assertSame('WAGES_BOARD', $resolved->code);
    }

    public function test_category_and_employment_pay_group_are_ignored(): void
    {
        $executive = PayGroup::query()->where('code', 'EXECUTIVE')->firstOrFail();
        $wages = PayGroup::query()->where('code', 'WAGES_BOARD')->firstOrFail();
        $employment = $this->employmentWithRegulation('SHO');
        $category = EmployeeCategory::factory()->create(['pay_group_id' => $executive->id]);
        $employment->update([
            'employee_category_id' => $category->id,
            'pay_group_id' => $wages->id,
        ]);

        $resolved = app(PayGroupResolver::class)->resolve($employment->fresh(), '2026-12-31');

        $this->assertSame('SHOP_OFFICE', $resolved->code);
    }

    public function test_missing_regulation_throws(): void
    {
        $employment = $this->hired();

        $this->expectException(PayGroupMissing::class);
        app(PayGroupResolver::class)->resolve($employment, '2026-12-31');
    }

    private function employmentWithRegulation(string $code): \Modules\CoreHr\Models\Employment
    {
        $employment = $this->hired();
        $staff = StaffWorkCategory::query()->where('code', $code)->sole();
        $employment->update(['staff_work_category_id' => $staff->id]);

        return $employment->fresh();
    }
}
