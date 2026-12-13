<?php

namespace Modules\Payroll\Tests\Feature;

use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Enums\PayRateStatus;
use Modules\Payroll\Exceptions\InvalidPayRate;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRate;
use Modules\Payroll\Services\PayRateService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class PayRateServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_create_closes_previous_open_rate_for_same_component(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayComponentSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $hostel = PayComponent::query()->where('code', 'HOSTEL')->firstOrFail();
        $service = app(PayRateService::class);

        $first = $service->create([
            'company_id' => $company->id,
            'pay_component_id' => $hostel->id,
            'amount' => '1000.00',
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
        ]);
        $second = $service->create([
            'company_id' => $company->id,
            'pay_component_id' => $hostel->id,
            'amount' => '1500.00',
            'effective_from' => '2026-03-01',
            'status' => 'ACTIVE',
            'remark' => 'Raise',
        ]);

        $first->refresh();
        $this->assertSame('2026-02-28', $first->effective_to?->toDateString());
        $this->assertNull($second->effective_to);
        $this->assertSame('1500.00', (string) $second->amount);
        $this->assertSame(2, PayRate::query()->where('company_id', $company->id)->where('pay_component_id', $hostel->id)->count());

        $current = $service->currentFor($company->id, 'HOSTEL', '2026-03-15');
        $this->assertNotNull($current);
        $this->assertSame($second->id, $current->id);
    }

    public function test_create_rejects_invalid_amount(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayComponentSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $hostel = PayComponent::query()->where('code', 'HOSTEL')->firstOrFail();

        $this->expectException(InvalidPayRate::class);
        app(PayRateService::class)->create([
            'company_id' => $company->id,
            'pay_component_id' => $hostel->id,
            'amount' => 'abc',
            'effective_from' => '2026-01-01',
            'status' => PayRateStatus::ACTIVE->value,
        ]);
    }

    public function test_breakfast_component_is_seeded_and_attachable(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayComponentSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $breakfast = PayComponent::query()->where('code', 'BREAKFAST')->firstOrFail();

        $rate = app(PayRateService::class)->create([
            'company_id' => $company->id,
            'pay_component_id' => $breakfast->id,
            'amount' => '500.00',
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
        ]);

        $this->assertSame('500.00', (string) $rate->amount);
        $this->assertSame($company->id, $rate->company_id);
    }
}
