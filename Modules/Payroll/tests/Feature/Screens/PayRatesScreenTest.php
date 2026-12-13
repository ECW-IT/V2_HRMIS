<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Enums\PayRateStatus;
use Modules\Payroll\Livewire\PayRatesIndex;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRate;
use Modules\Payroll\Services\PayRateService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class PayRatesScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_screen_needs_its_permission_and_saves_a_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayComponentSeeder::class);
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);
        $this->get(route('payroll.pay-rates'))->assertForbidden();

        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $this->get(route('payroll.pay-rates'))->assertOk();

        $hostel = PayComponent::query()->where('code', 'HOSTEL')->firstOrFail();

        Livewire::test(PayRatesIndex::class)
            ->call('openCreate')
            ->set('pay_component_id', (string) $hostel->id)
            ->set('amount', '2500.00')
            ->set('effective_from', '2026-02')
            ->set('status', 'ACTIVE')
            ->set('remark', 'Company hostel rate')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('2500.00')
            ->assertDontSee('Emp no');

        $rate = PayRate::query()->where('pay_component_id', $hostel->id)->first();
        $this->assertNotNull($rate);
        $this->assertSame($company->id, $rate->company_id);
        $this->assertSame('2500.00', (string) $rate->amount);
        $this->assertSame(PayRateStatus::ACTIVE, $rate->status);
        $this->assertSame('Company hostel rate', $rate->remark);
    }

    public function test_edit_and_deactivate_pay_rate(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PayComponentSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $hostel = PayComponent::query()->where('code', 'HOSTEL')->firstOrFail();

        $rate = app(PayRateService::class)->create([
            'company_id' => $company->id,
            'pay_component_id' => $hostel->id,
            'amount' => '3000.00',
            'effective_from' => '2026-01-01',
            'status' => PayRateStatus::ACTIVE->value,
        ]);

        Livewire::test(PayRatesIndex::class)
            ->call('openEdit', $rate->id)
            ->set('amount', '3200.50')
            ->set('remark', 'Adjusted')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $rate->refresh();
        $this->assertSame('3200.50', (string) $rate->amount);
        $this->assertSame('Adjusted', $rate->remark);

        Livewire::test(PayRatesIndex::class)
            ->call('deactivate', $rate->id)
            ->assertHasNoErrors();

        $rate->refresh();
        $this->assertSame(PayRateStatus::INACTIVE, $rate->status);
        $this->assertNotNull($rate->effective_to);
    }
}
