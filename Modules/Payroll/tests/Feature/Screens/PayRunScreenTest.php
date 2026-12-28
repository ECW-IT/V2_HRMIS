<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Calendar\Enums\PeriodStatus;
use Modules\Calendar\Models\PayPeriod;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\Company;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Enums\ExtraDayMethod;
use Modules\Payroll\Enums\OverrideStatus;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Livewire\CategoryPayRulesIndex;
use Modules\Payroll\Livewire\PayRunShow;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Models\PayRunLine;
use Modules\Payroll\Models\PayRunOverride;
use Modules\Payroll\Services\PayRuleService;
use Modules\Payroll\Services\PayRunService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class PayRunScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_a_user_without_a_pay_run_permission_is_forbidden(): void
    {
        $company = $this->company();
        $run = $this->runFor($company);

        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);

        $this->get(route('payroll.pay-runs'))->assertForbidden();
        $this->get(route('payroll.pay-runs.show', $run))->assertForbidden();
    }

    public function test_pay_runs_landing_opens_the_latest_month_without_the_period_list(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $this->runForMonth($company, 2026, 9);
        $this->runForMonth($company, 2026, 11);

        $this->get(route('payroll.pay-runs'))
            ->assertOk()
            ->assertDontSee('New pay run')
            ->assertDontSee('No pay runs yet.')
            ->assertSee('Pay run 2026-11')
            ->assertSee('Year')
            ->assertSee('Month')
            ->assertSee('Calculate');

        Livewire::test(PayRunShow::class)
            ->assertSet('year', '2026')
            ->assertSet('month', '11')
            ->assertSee('Pay run 2026-11')
            ->assertDontSee('New pay run');
    }

    public function test_changing_year_and_month_loads_that_pay_run(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $this->runForMonth($company, 2026, 9);
        $this->runForMonth($company, 2026, 11);

        Livewire::test(PayRunShow::class)
            ->assertSee('Pay run 2026-11')
            ->set('year', '2026')
            ->set('month', '9')
            ->assertSee('Pay run 2026-09')
            ->assertDontSee('Pay run 2026-11')
            ->assertSee('Calculate');
    }

    public function test_a_payroll_officer_opens_one_draft_run_for_a_period(): void
    {
        $this->travelTo('2026-12-15');

        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        PayPeriod::factory()->create([
            'company_id' => $company->id,
            'year' => 2026,
            'month' => 12,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'status' => PeriodStatus::OPEN,
        ]);

        Livewire::test(PayRunShow::class)
            ->set('year', '2026')
            ->set('month', '12')
            ->assertHasNoErrors()
            ->assertSee('2026-12')
            ->set('year', '2026')
            ->set('month', '12')
            ->assertHasNoErrors();

        $this->assertSame(1, PayRun::query()->count());
        $this->assertSame(PayRunStatus::DRAFT, PayRun::query()->first()->status);
    }

    public function test_an_hr_manager_sees_no_pay_run_for_a_month_without_one(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $this->runForMonth($company, 2026, 9);

        Livewire::test(PayRunShow::class)
            ->assertSee('Pay run 2026-09')
            ->set('year', '2026')
            ->set('month', '10')
            ->assertSee('No pay run for this month.');

        $this->assertSame(1, PayRun::query()->count());
    }

    public function test_employee_number_search_hides_non_matching_rows(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $run = $this->runForMonth($company, 2026, 9);
        $kept = $this->employeeOnRun($run, 'ECW 111', 'Avishka');
        $hidden = $this->employeeOnRun($run, 'ECW 222', 'Nimal');

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->assertSeeHtml('wire:key="pay-run-employee-'.$kept->id.'"')
            ->assertSeeHtml('wire:key="pay-run-employee-'.$hidden->id.'"')
            ->set('filterEmployeeNo', 'ECW 111')
            ->assertSeeHtml('wire:key="pay-run-employee-'.$kept->id.'"')
            ->assertDontSeeHtml('wire:key="pay-run-employee-'.$hidden->id.'"');
    }

    public function test_calling_name_search_matches_the_person_calling_name(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $run = $this->runForMonth($company, 2026, 9);
        $kept = $this->employeeOnRun($run, 'ECW 111', 'Avishka', 'R. P. A. Jayarathna');
        $hidden = $this->employeeOnRun($run, 'ECW 222', 'Nimal', 'N. Perera');

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->assertSeeHtml('wire:key="pay-run-employee-'.$kept->id.'"')
            ->assertSeeHtml('wire:key="pay-run-employee-'.$hidden->id.'"')
            ->set('filterCallingName', 'Avishka')
            ->assertSeeHtml('wire:key="pay-run-employee-'.$kept->id.'"')
            ->assertDontSeeHtml('wire:key="pay-run-employee-'.$hidden->id.'"');
    }

    public function test_an_hr_manager_can_open_the_detail_page_but_cannot_calculate(): void
    {
        $company = $this->company();
        $run = $this->runFor($company);
        $other = $this->company();
        $otherRun = $this->runFor($other);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        $this->get(route('payroll.pay-runs.show', $run))->assertOk();
        $this->get(route('payroll.pay-runs.show', $otherRun))->assertNotFound();

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('calculate')
            ->assertForbidden();
    }

    public function test_calculate_shows_the_processing_time(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->travelTo('2026-12-15');

        $company = $this->company();
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $employment = $this->paid('2026-01-01', $company);
        app(PayRuleService::class)->setExtraDayMethod(
            $this->categoryFor($employment),
            ExtraDayMethod::HOURLY,
            '2026-01-01',
        );

        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $run = app(PayRunService::class)->open($period, $officer);

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->assertSee('Calculating pay run. Processing time:')
            ->call('calculate')
            ->assertSee('Calculated in')
            ->assertSee('sec')
            ->assertSet('processingLabel', fn (?string $label) => is_string($label) && str_starts_with($label, 'Calculated in'));

        $this->assertSame(PayRunStatus::CALCULATED, $run->fresh()->status);
    }

    public function test_recalculate_shows_the_processing_time(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->travelTo('2026-12-15');

        $company = $this->company();
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $employment = $this->paid('2026-01-01', $company);
        app(PayRuleService::class)->setExtraDayMethod(
            $this->categoryFor($employment),
            ExtraDayMethod::HOURLY,
            '2026-01-01',
        );

        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $run = app(PayRunService::class)->open($period, $officer);
        app(PayRunService::class)->calculate($run, $officer);

        Livewire::test(PayRunShow::class, ['run' => $run->fresh()])
            ->assertSee('Calculating pay run. Processing time:')
            ->call('recalculate', $employment->id)
            ->assertSee('Calculated in')
            ->assertSee('sec')
            ->assertSet('processingLabel', fn (?string $label) => is_string($label) && str_starts_with($label, 'Calculated in'));
    }

    public function test_employee_number_search_calculates_only_that_employee_and_shows_processing_time(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->travelTo('2026-12-15');

        $company = $this->company();
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $first = $this->paid('2026-01-01', $company);
        $second = $this->paid('2026-01-01', $company);
        foreach ([$first, $second] as $employment) {
            app(PayRuleService::class)->setExtraDayMethod(
                $this->categoryFor($employment),
                ExtraDayMethod::HOURLY,
                '2026-01-01',
            );
        }

        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $run = app(PayRunService::class)->open($period, $officer);
        app(PayRunService::class)->calculate($run, $officer);

        $other = PayRunEmployee::query()
            ->where('pay_run_id', $run->id)
            ->where('employment_id', $second->id)
            ->firstOrFail();
        $otherId = (int) $other->id;
        $otherNet = (string) $other->net_pay;

        Livewire::test(PayRunShow::class, ['run' => $run->fresh()])
            ->set('filterEmployeeNo', $first->employee_no)
            ->assertSee('Calculating pay run. Processing time:')
            ->call('calculate')
            ->assertSee('Calculated in')
            ->assertSee('sec')
            ->assertSet('processingLabel', fn (?string $label) => is_string($label) && str_starts_with($label, 'Calculated in'))
            ->assertSee($first->employee_no)
            ->assertDontSee($second->employee_no);

        $freshOther = PayRunEmployee::query()
            ->where('pay_run_id', $run->id)
            ->where('employment_id', $second->id)
            ->firstOrFail();
        $this->assertSame($otherId, (int) $freshOther->id);
        $this->assertSame($otherNet, (string) $freshOther->net_pay);
        $this->assertSame(
            1,
            PayRunEmployee::query()->where('pay_run_id', $run->id)->where('employment_id', $first->id)->count(),
        );
    }

    public function test_calling_name_search_calculates_only_that_employee_and_shows_processing_time(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->travelTo('2026-12-15');

        $company = $this->company();
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $first = $this->paid('2026-01-01', $company);
        $second = $this->paid('2026-01-01', $company);
        $first->person->update(['calling_name' => 'Avishka']);
        $second->person->update(['calling_name' => 'Nimal']);
        foreach ([$first, $second] as $employment) {
            app(PayRuleService::class)->setExtraDayMethod(
                $this->categoryFor($employment),
                ExtraDayMethod::HOURLY,
                '2026-01-01',
            );
        }

        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $run = app(PayRunService::class)->open($period, $officer);
        app(PayRunService::class)->calculate($run, $officer);

        $other = PayRunEmployee::query()
            ->where('pay_run_id', $run->id)
            ->where('employment_id', $second->id)
            ->firstOrFail();
        $otherId = (int) $other->id;
        $otherNet = (string) $other->net_pay;

        Livewire::test(PayRunShow::class, ['run' => $run->fresh()])
            ->set('filterCallingName', 'Avishka')
            ->assertSee('Calculating pay run. Processing time:')
            ->call('calculate')
            ->assertSee('Calculated in')
            ->assertSee('sec')
            ->assertSet('processingLabel', fn (?string $label) => is_string($label) && str_starts_with($label, 'Calculated in'))
            ->assertSee($first->employee_no)
            ->assertDontSee($second->employee_no);

        $freshOther = PayRunEmployee::query()
            ->where('pay_run_id', $run->id)
            ->where('employment_id', $second->id)
            ->firstOrFail();
        $this->assertSame($otherId, (int) $freshOther->id);
        $this->assertSame($otherNet, (string) $freshOther->net_pay);
        $this->assertSame(
            1,
            PayRunEmployee::query()->where('pay_run_id', $run->id)->where('employment_id', $first->id)->count(),
        );
    }

    public function test_calculate_shows_a_blocked_message_and_leaves_the_run_draft(): void
    {
        $company = $this->company();
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $november = $this->closedPeriod($company, '2026-11');
        app(PayRunService::class)->open($november, $officer);

        $december = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $run = app(PayRunService::class)->open($december, $officer);

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('calculate')
            ->assertSee('The pay run cannot be calculated.')
            ->assertSee("The previous period's pay run is not locked");

        $this->assertSame(PayRunStatus::DRAFT, $run->fresh()->status);
    }

    public function test_super_admin_sees_missing_extra_day_categories_and_can_open_rules(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $employment = $this->paid();
        $company = $employment->company;
        $category = $this->categoryFor($employment);
        $period = $this->closedPeriod($company);
        $this->summary($employment, $period);

        $admin = $this->loginAs('super-admin', $company);
        CompanyContext::set($company->id);

        $run = app(PayRunService::class)->open($period, $admin);

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('calculate')
            ->assertSee('The pay run cannot be calculated.')
            ->assertSee('Categories in the run without an extra-day method')
            ->assertSee($category->name)
            ->assertSee('Open category pay rules')
            ->assertSet('showCategoryPayRulesLink', true);

        $this->get(route('payroll.category-pay-rules'))->assertOk();
        Livewire::test(CategoryPayRulesIndex::class)
            ->call('openCreate')
            ->assertSet('showForm', true);
    }

    public function test_approve_send_back_and_lock_follow_the_run_status(): void
    {
        $company = $this->company();
        $officer = $this->loginAs('payroll-officer', $company);
        $approver = User::factory()
            ->forCompanies([$company])
            ->withRole('hr-manager')
            ->create(['must_change_password' => false]);

        CompanyContext::set($company->id);

        $run = PayRun::factory()->create([
            'company_id' => $company->id,
            'pay_period_id' => PayPeriod::factory()->create(['company_id' => $company->id])->id,
            'status' => PayRunStatus::CALCULATED,
            'error_count' => 0,
            'calculated_by' => $officer->id,
            'calculated_at' => now(),
            'time_summary_version' => null,
        ]);

        $this->actingAs($approver);

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('approve')
            ->set('sendBackReason', '')
            ->call('sendBack')
            ->assertSee('A reason is required.')
            ->set('sendBackReason', 'Figures need another look')
            ->call('sendBack')
            ->call('approve');

        $this->assertSame(PayRunStatus::APPROVED, $run->fresh()->status);

        $this->actingAs($officer);
        CompanyContext::set($company->id);

        Livewire::test(PayRunShow::class, ['run' => $run->fresh()])
            ->call('lock');

        $this->assertSame(PayRunStatus::LOCKED, $run->fresh()->status);
    }

    public function test_salary_modal_highlights_edited_amounts(): void
    {
        $company = $this->company();
        $user = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        [$run, $employee] = $this->calculatedRunWithBasicLine($company);
        $line = $employee->lines()->where('code', 'BASIC')->firstOrFail();

        $component = Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('selectEmployee', $employee->id)
            ->assertDontSeeHtml('data-edited-amount=')
            ->assertDontSeeHtml('placeholder="At least 10 characters"');

        $override = PayRunOverride::factory()->create([
            'pay_run_id' => $run->id,
            'employment_id' => $employee->employment_id,
            'pay_component_id' => $line->pay_component_id,
            'amount' => '42000.00',
            'reason' => 'Fix',
            'status' => OverrideStatus::PENDING,
            'set_by' => $user->id,
        ]);

        $component->call('$refresh')
            ->assertSeeHtml('data-edited-amount="pending"')
            ->assertSee('Pending approval: 42000.00');

        $override->update(['status' => OverrideStatus::APPROVED]);
        $line->update(['amount' => '42000.00', 'is_override' => true]);

        $component->call('$refresh')
            ->assertSeeHtml('data-edited-amount="edited"')
            ->assertDontSeeHtml('data-edited-amount="pending"')
            ->assertSee('Edited');

        $override->update(['status' => OverrideStatus::CANCELLED, 'cancelled_at' => now()]);
        $line->update(['amount' => '43125.00', 'is_override' => false]);

        $component->call('$refresh')
            ->assertDontSeeHtml('data-edited-amount=');
    }

    public function test_selecting_an_employee_shows_component_names_without_how_calculated_for_payroll_officer(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        [$run, $employee, $basicName] = $this->calculatedRunWithBasicLine($company);

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('selectEmployee', $employee->id)
            ->assertSee('Salary details')
            ->assertSee('Expected days')
            ->assertSee('Credited days')
            ->assertSee($basicName)
            ->assertDontSeeHtml('>How calculated</th>')
            ->assertDontSee('45000.00 × 23.00 ÷ 24.0 = 43125.00')
            ->call('selectEmployee', $employee->id)
            ->assertSet('selectedEmployeeId', null)
            ->assertDontSee('Salary details');
    }

    public function test_super_admin_sees_how_basic_was_calculated(): void
    {
        $company = $this->company();
        $this->loginAs('super-admin', $company);
        CompanyContext::set($company->id);

        [$run, $employee] = $this->calculatedRunWithBasicLine($company);

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('selectEmployee', $employee->id)
            ->assertSee('Salary details')
            ->assertSee('Expected days')
            ->assertSee('Credited days')
            ->assertDontSeeHtml('>How calculated</th>')
            ->assertDontSee('45000.00 × 23.00 ÷ 24.0 = 43125.00')
            ->call('toggleHowCalculated')
            ->assertSet('showHowCalculated', true)
            ->assertSeeHtml('>How calculated</th>')
            ->assertSee('45000.00 × 23.00 ÷ 24.0 = 43125.00')
            ->call('toggleHowCalculated')
            ->assertSet('showHowCalculated', false)
            ->assertDontSeeHtml('>How calculated</th>');
    }

    public function test_salary_modal_shows_edit_and_add_override_for_payroll_officer(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        [$run, $employee] = $this->calculatedRunWithBasicLine($company);

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('selectEmployee', $employee->id)
            ->assertSee('Salary details')
            ->assertSee('Add or edit override')
            ->assertSee('Submit for approval')
            ->assertSeeHtml('>Edit</button>');
    }

    public function test_salary_modal_override_submit_creates_a_pending_override(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->travelTo('2026-12-15');

        $company = $this->company();
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $employment = $this->paid('2026-01-01', $company);
        app(PayRuleService::class)->setExtraDayMethod(
            $this->categoryFor($employment),
            ExtraDayMethod::HOURLY,
            '2026-01-01',
        );

        $period = $this->closedPeriod($company);
        $this->summary($employment, $period);
        $run = app(PayRunService::class)->calculate(
            app(PayRunService::class)->open($period, $officer),
            $officer,
        );
        $employee = PayRunEmployee::query()
            ->where('pay_run_id', $run->id)
            ->where('employment_id', $employment->id)
            ->firstOrFail();
        $basicAmount = (string) $employee->lines()->where('code', 'BASIC')->value('amount');

        Livewire::test(PayRunShow::class, ['run' => $run->fresh()])
            ->call('selectEmployee', $employee->id)
            ->call('fillOverrideFromLine', 'BASIC', $basicAmount)
            ->set('overrideAmount', '40000.00')
            ->set('overrideReason', 'Fix')
            ->call('setOverride')
            ->assertHasNoErrors()
            ->assertSee('Override submitted for approval.')
            ->assertSeeHtml('data-edited-amount="pending"')
            ->assertSee('Pending approval: 40000.00');

        $override = PayRunOverride::query()->first();
        $this->assertNotNull($override);
        $this->assertSame(OverrideStatus::PENDING, $override->status);
        $this->assertSame('40000.00', (string) $override->amount);
        $this->assertSame($basicAmount, (string) $employee->fresh()->lines()->where('code', 'BASIC')->value('amount'));
    }

    public function test_user_without_override_permission_does_not_see_modal_override_form(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        [$run, $employee] = $this->calculatedRunWithBasicLine($company);

        Livewire::test(PayRunShow::class, ['run' => $run])
            ->call('selectEmployee', $employee->id)
            ->assertSee('Salary details')
            ->assertDontSee('Add or edit override')
            ->assertDontSeeHtml('>Edit</button>');
    }

    public function test_pay_run_page_can_select_all_payslips_for_batch_download(): void
    {
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        [$run, $employee] = $this->calculatedRunWithBasicLine($company);

        $component = Livewire::test(PayRunShow::class, ['run' => $run])
            ->assertSee('Download selected')
            ->assertSee('View payslip')
            ->call('selectAllPayslips');

        $this->assertContains((string) $employee->id, $component->get('selectedPayslipIds'));

        $component
            ->call('clearPayslipSelection')
            ->assertSet('selectedPayslipIds', []);
    }

    /** @return array{0: PayRun, 1: PayRunEmployee, 2: string} */
    private function calculatedRunWithBasicLine(Company $company): array
    {
        $run = PayRun::factory()->create([
            'company_id' => $company->id,
            'pay_period_id' => PayPeriod::factory()->create(['company_id' => $company->id])->id,
            'status' => PayRunStatus::CALCULATED,
        ]);
        $employment = Employment::factory()->create(['company_id' => $company->id]);
        $employee = PayRunEmployee::factory()->create([
            'pay_run_id' => $run->id,
            'company_id' => $company->id,
            'employment_id' => $employment->id,
            'basic_salary' => '45000.00',
            'expected_days' => '24.0',
            'credited_days' => '23.00',
            'nopay_days' => '1.00',
            'late_minutes_chargeable' => 0,
            'ot_minutes' => 0,
        ]);

        $basic = PayComponent::query()->where('code', 'BASIC')->first()
            ?? PayComponent::factory()->create(['code' => 'BASIC', 'name' => 'Basic salary']);

        PayRunLine::factory()->create([
            'pay_run_employee_id' => $employee->id,
            'pay_component_id' => $basic->id,
            'code' => 'BASIC',
            'kind' => ComponentKind::EARNING,
            'quantity' => '23.00',
            'rate' => '45000.00',
            'amount' => '43125.00',
            'display_order' => 10,
        ]);

        return [$run, $employee, (string) $basic->name];
    }

    private function runFor(Company $company): PayRun
    {
        return PayRun::factory()->create([
            'company_id' => $company->id,
            'pay_period_id' => PayPeriod::factory()->create(['company_id' => $company->id])->id,
        ]);
    }

    private function runForMonth(Company $company, int $year, int $month): PayRun
    {
        $start = sprintf('%04d-%02d-01', $year, $month);

        return PayRun::factory()->create([
            'company_id' => $company->id,
            'pay_period_id' => PayPeriod::factory()->create([
                'company_id' => $company->id,
                'year' => $year,
                'month' => $month,
                'start_date' => $start,
                'end_date' => date('Y-m-t', strtotime($start)),
            ])->id,
            'status' => PayRunStatus::CALCULATED,
        ]);
    }

    private function employeeOnRun(PayRun $run, string $employeeNo, string $callingName, string $name = 'Test Employee'): PayRunEmployee
    {
        $employment = Employment::factory()->create([
            'company_id' => $run->company_id,
            'employee_no' => $employeeNo,
        ]);
        $employment->person->update(['calling_name' => $callingName]);

        return PayRunEmployee::factory()->create([
            'pay_run_id' => $run->id,
            'company_id' => $run->company_id,
            'employment_id' => $employment->id,
            'employee_no' => $employeeNo,
            'name' => $name,
        ]);
    }
}
