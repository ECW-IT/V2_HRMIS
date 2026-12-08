<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\CoreHr\Livewire\EmployeesIndex;
use Modules\Payroll\Livewire\EmployeeCompensationPanel;
use Modules\Payroll\Models\EmployeeCompensation;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Services\CompensationService;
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

    public function test_edit_modal_pay_step_can_open_add_component(): void
    {
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);

        $this->loginAs('hr-manager', $company);

        Livewire::test(EmployeesIndex::class)
            ->call('openEdit', $employment->id)
            ->call('setEditStep', 3)
            ->assertSet('editStep', 3)
            ->assertSee('Pay and bank');

        Livewire::test(EmployeeCompensationPanel::class, ['employment' => $employment])
            ->call('openComponent')
            ->assertHasNoErrors()
            ->assertSet('showComponentForm', true)
            ->assertSee('Add component')
            ->assertSee('Search component');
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
}
