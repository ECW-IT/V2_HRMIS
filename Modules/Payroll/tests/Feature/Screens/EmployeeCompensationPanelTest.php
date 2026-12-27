<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Support\Company\CompanyContext;
use Database\Seeders\ApprovalDefinitionSeeder;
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
use Modules\Workflow\Models\ApprovalRequest;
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

    public function test_profile_sheet_allows_a_zero_component_amount(): void
    {
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->set('component_code', 'FUEL')
            ->set('component_amount', '0')
            ->call('addDraftComponent')
            ->assertHasNoErrors()
            ->assertSet('formError', null)
            ->assertSee('Fuel allowance')
            ->assertSee('0.00')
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

    public function test_edit_form_does_not_submit_unchanged_compensation(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->call('saveFromEditForm', 'mjk,j', '2026-12-19')
            ->assertHasNoErrors()
            ->assertSet('formError', null);

        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_edit_form_submits_compensation_when_salary_changes(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->set('basic_salary', '65000.00')
            ->call('saveFromEditForm', 'Increment', '2026-12-19')
            ->assertHasNoErrors()
            ->assertSet('formError', null);

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame('SET_COMPENSATION', $request->payload['operation']);
        $this->assertSame('65000.00', $request->payload['basic_salary']);
    }

    public function test_edit_form_approval_payload_includes_super_ot_rate(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->assertSee('Super OT Rate')
            ->set('super_ot_rate', '100.00')
            ->assertSee('100.00')
            ->call('saveFromEditForm', 'Set Super OT Rate', '2026-12-19')
            ->assertHasNoErrors()
            ->assertSet('formError', null);

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame('SET_COMPENSATION', $request->payload['operation']);
        $this->assertSame('100.00', $request->payload['super_ot_rate']);
    }

    public function test_edit_form_meals_change_stores_one_field_row(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);
        $meals = PayComponent::query()->where('code', 'MEALS')->firstOrFail();
        $row = EmployeeComponent::query()->create([
            'company_id' => $employment->company_id,
            'employment_id' => $employment->id,
            'pay_component_id' => $meals->id,
            'amount' => '3500.00',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->call('startEditOpenComponent', $row->id)
            ->set('component_amount', '5000.00')
            ->call('saveFromEditForm', 'Meals change', '2026-01-01')
            ->assertHasNoErrors()
            ->assertSet('formError', null);

        $this->assertSame(0, ApprovalRequest::query()->where('payload->operation', 'SET_COMPENSATION')->count());

        $request = ApprovalRequest::query()->where('payload->operation', 'CHANGE_COMPONENT')->sole();
        $this->assertSame('5000.00', $request->payload['amount']);
        $this->assertSame('Meals change', $request->reason);

        $rows = ApprovalRequest::query()->where('group_id', $request->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('Meals', $rows[0]->field);
        $this->assertSame('3500.00', $rows[0]->old_value);
        $this->assertSame('5000.00', $rows[0]->new_value);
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
        $lunch = PayComponent::query()->where('code', 'LUNCH')->firstOrFail();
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
        $rates->create([
            'company_id' => $company->id,
            'pay_component_id' => $lunch->id,
            'amount' => '400.00',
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
            ->set('foodLunch', true)
            ->assertSet('lunchAmount', '400.00')
            ->assertSet('mealsAmount', '700.00')
            ->assertSee('Meals')
            ->assertSee('700.00')
            ->call('saveFromEditForm')
            ->assertHasNoErrors()
            ->assertSet('formError', null);

        $employment->refresh();
        $this->assertTrue($employment->hostel_available);
        $this->assertTrue($employment->food_breakfast);
        $this->assertTrue($employment->food_lunch);
        $this->assertFalse($employment->food_dinner);
    }

    public function test_profile_sheet_fills_left_meals_amount_from_ticked_meal_rates(): void
    {
        $this->seed(PayComponentSeeder::class);
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);
        $meals = PayComponent::query()->where('code', 'MEALS')->firstOrFail();
        EmployeeComponent::query()->create([
            'company_id' => $employment->company_id,
            'employment_id' => $employment->id,
            'pay_component_id' => $meals->id,
            'amount' => '0.00',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $breakfast = PayComponent::query()->where('code', 'BREAKFAST')->firstOrFail();
        $lunch = PayComponent::query()->where('code', 'LUNCH')->firstOrFail();
        $rates = app(PayRateService::class);
        $rates->create([
            'company_id' => $company->id,
            'pay_component_id' => $breakfast->id,
            'amount' => '2000.00',
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
        ]);
        $rates->create([
            'company_id' => $company->id,
            'pay_component_id' => $lunch->id,
            'amount' => '2000.00',
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
        ]);

        $html = Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $employment,
            'profileSheet' => true,
        ])
            ->set('foodBreakfast', true)
            ->set('foodLunch', true)
            ->assertSet('mealsAmount', '4,000.00')
            ->html();

        $this->assertMatchesRegularExpression(
            '/<dt>\s*Meals\s*<\/dt>\s*<dd[^>]*>\s*4,000\.00/s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<dt>\s*Meals\s*<\/dt>\s*<dd[^>]*>\s*0\.00/s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<dt>\s*Meals\s*<\/dt>[\s\S]*?wire:click="startEditOpenComponent/s',
            $html,
        );
    }
}
