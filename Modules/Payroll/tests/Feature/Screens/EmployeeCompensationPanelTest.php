<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\CoreHr\Livewire\EmployeeEdit;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Livewire\EmployeeCompensationPanel;
use Modules\Payroll\Models\EmployeeCompensation;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;
use Modules\Payroll\Services\PayRateService;
use Modules\Workflow\Models\ApprovalDefinition;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class EmployeeCompensationPanelTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_add_component_opens_without_error_and_excludes_open_codes(): void
    {
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company, [], [
            'PERF' => '5000.00',
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, ['employment' => $employment])
            ->call('openComponent')
            ->assertHasNoErrors()
            ->assertSet('showComponentForm', true)
            ->assertSet('component_kind', 'EARNING')
            ->assertSee('Add component')
            ->assertSee('Select')
            ->assertSee('Earning')
            ->assertSee('Deduction')
            ->assertDontSee('PERF')
            ->assertSee('TRAVEL')
            ->assertSee('INCENTIVE_1')
            ->set('component_kind', 'DEDUCTION')
            ->assertDontSee('TRAVEL')
            ->assertSee('HOSTEL');
    }

    public function test_table_shows_open_components_only(): void
    {
        $this->travelTo('2026-06-15');

        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company, [], [
            'PERF' => '5000.00',
            'TRAVEL' => '2500.00',
            'HOSTEL' => '1500.00',
        ]);

        $perf = EmployeeComponent::query()
            ->where('employment_id', $employment->id)
            ->whereHas('payComponent', fn ($q) => $q->where('code', 'PERF'))
            ->firstOrFail();

        app(CompensationService::class)->endComponent($perf, '2026-05-31');

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, ['employment' => $employment->fresh()])
            ->assertSee('Earnings')
            ->assertSee('Deductions')
            ->assertSee('Travel allowance')
            ->assertSee('2500.00')
            ->assertSee('Hostel')
            ->assertSee('1500.00')
            ->assertDontSee('5000.00')
            ->call('openComponent')
            ->assertSee('Add component')
            ->assertSee('PERF')
            ->assertDontSee('TRAVEL')
            ->set('component_kind', 'DEDUCTION')
            ->assertDontSee('HOSTEL');
    }

    public function test_edit_page_pay_section_can_open_add_component(): void
    {
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EmployeeEdit::class, ['employment' => $employment])
            ->assertSee('Salary details')
            ->assertSee('Basic salary')
            ->assertSee('Allowance / deduction');

        Livewire::test(EmployeeCompensationPanel::class, ['employment' => $employment])
            ->call('openComponent')
            ->assertHasNoErrors()
            ->assertSet('showComponentForm', true)
            ->assertSee('Add component')
            ->assertSee('Search component');
    }

    public function test_profile_sheet_add_draft_component_appears_in_footer(): void
    {
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->assertSee('Salary details')
            ->assertSee('Basic salary')
            ->set('basic_salary', '5000.00')
            ->assertSee('5,000.00')
            ->set('component_code', 'FUEL')
            ->set('component_amount', '10000.00')
            ->call('addDraftComponent')
            ->assertHasNoErrors()
            ->assertSee('Fuel allowance')
            ->assertSee('10,000.00')
            ->assertSee('(pending)');
    }

    public function test_profile_sheet_shows_calculated_ot_amount_in_footer(): void
    {
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        // 50000 × 1.50 ÷ 240 = 312.50
        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->set('basic_salary', '50000.00')
            ->set('ot_rate_mode', 'CALCULATED')
            ->assertSee('312.50')
            ->assertDontSeeHtml('>CALCULATED</dd>');
    }

    public function test_profile_sheet_can_edit_open_performance_allowance(): void
    {
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company, [], [
            'PERF' => '20000.00',
        ]);

        $perf = EmployeeComponent::query()
            ->where('employment_id', $employment->id)
            ->whereHas('payComponent', fn ($q) => $q->where('code', 'PERF'))
            ->firstOrFail();

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $component = Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->assertSee('Performance allowance')
            ->assertSet('performanceAmount', (string) $perf->amount)
            ->set('performanceAmount', '25000.00')
            ->assertHasNoErrors();

        $this->assertTrue(
            collect($component->get('draftComponentChanges'))
                ->contains(fn ($row) => ($row['code'] ?? null) === 'PERF' && ($row['amount'] ?? null) === '25000.00')
        );
    }

    public function test_current_and_form_show_attendance_tier_with_amount(): void
    {
        $this->travelTo('2026-06-15');

        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company, [
            'attendance_tier_code' => 'T1',
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, ['employment' => $employment])
            ->assertSee('Attendance T1 (5,000.00)')
            ->assertSee('Attendance tier')
            ->call('openCompensation')
            ->assertSet('showCompensationForm', true)
            ->assertSet('attendance_tier_code', 'T1')
            ->assertSeeHtml('>T1 — 5,000</option>');
    }

    public function test_change_compensation_can_set_attendance_tier(): void
    {
        $this->travelTo('2026-06-15');

        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);
        ApprovalDefinition::query()->create([
            'code' => 'COMPENSATION_CHANGE',
            'name' => 'Compensation change',
            'is_active' => true,
        ]);

        $this->loginAs('super-admin', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, ['employment' => $employment])
            ->call('openCompensation')
            ->set('from', '2026-07-01')
            ->set('basic_salary', '60000.00')
            ->set('ot_rate_mode', 'CALCULATED')
            ->set('attendance_tier_code', 'T2')
            ->set('change_reason', 'Set attendance tier')
            ->call('saveCompensation')
            ->assertHasNoErrors()
            ->assertSet('showCompensationForm', false);

        $row = EmployeeCompensation::query()
            ->where('employment_id', $employment->id)
            ->whereDate('effective_from', '2026-07-01')
            ->first();

        $this->assertNotNull($row);
        $this->assertSame('T2', $row->attendance_tier_code);
    }

    public function test_profile_sheet_can_edit_hostel_and_meal_flags_from_pay_rates(): void
    {
        $this->seed(PayComponentSeeder::class);
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $hostel = PayComponent::query()->where('code', 'HOSTEL')->firstOrFail();
        $breakfast = PayComponent::query()->where('code', 'BREAKFAST')->firstOrFail();
        $rates = app(PayRateService::class);
        $rates->create([
            'company_id' => $company->id,
            'pay_component_id' => $hostel->id,
            'amount' => '2000.00',
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
        ]);
        $rates->create([
            'company_id' => $company->id,
            'pay_component_id' => $breakfast->id,
            'amount' => '300.00',
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
        ]);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->set('basic_salary', '')
            ->set('hostelAvailable', true)
            ->assertSet('hostelPaidAmount', '2,000.00')
            ->set('foodBreakfast', true)
            ->assertSet('breakfastAmount', '300.00')
            ->call('saveFromEditForm')
            ->assertHasNoErrors()
            ->assertSet('formError', null);

        $employment->refresh();
        $this->assertTrue($employment->hostel_available);
        $this->assertTrue($employment->food_breakfast);
        $this->assertFalse($employment->food_lunch);
        $this->assertFalse($employment->food_dinner);
    }
}
