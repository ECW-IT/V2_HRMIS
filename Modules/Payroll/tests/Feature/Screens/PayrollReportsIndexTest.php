<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Payroll\Livewire\PayrollReportsIndex;
use Modules\Payroll\Tests\Support\ReportFixtures;
use Tests\TestCase;

class PayrollReportsIndexTest extends TestCase
{
    use RefreshDatabase;
    use ReportFixtures;

    public function test_payroll_reports_hub_lists_legacy_report_types(): void
    {
        $this->seedReportContext();
        $this->actingAs($this->viewer);
        CompanyContext::set($this->company->id);

        $this->get(route('reports.payroll'))
            ->assertOk()
            ->assertSee('Payroll Summary')
            ->assertSee('Payroll Reconciliation')
            ->assertSee('Employee Payroll')
            ->assertSee('Allowance Report (Selected Type)')
            ->assertSee('Deduction Report (Selected Type)')
            ->assertSee('OT Payment Report')
            ->assertSee('EPF / ETF Reports')
            ->assertSee('Salary Report (Cash | Bank)')
            ->assertSee('Pay slips')
            ->assertSeeHtml('md:grid-cols-4')
            ->assertDontSeeHtml('md:grid-cols-2')
            ->assertDontSeeHtml('md:col-span-2');
    }

    public function test_payroll_summary_runs_from_pay_run_details(): void
    {
        $this->seedReportContext();
        $this->buildLockedRun();
        $this->actingAs($this->viewer);
        CompanyContext::set($this->company->id);

        Livewire::test(PayrollReportsIndex::class)
            ->set('payRunId', (string) $this->run->id)
            ->set('reportType', 'summary')
            ->call('runReport')
            ->assertSet('error', null)
            ->assertSet('reportTitle', 'Payroll Summary — 2026-12')
            ->assertCount('rows', 3);
    }

    public function test_employee_payroll_filters_employee_and_shows_month_details(): void
    {
        $this->seedReportContext();
        $this->buildLockedRun();
        $this->actingAs($this->viewer);
        CompanyContext::set($this->company->id);

        $component = Livewire::test(PayrollReportsIndex::class)
            ->call('selectReport', 'employee_payroll')
            ->set('monthFrom', '2026-12')
            ->set('monthTo', '2026-12')
            ->set('employmentId', $this->employeeA->id)
            ->call('runReport')
            ->assertSet('error', null)
            ->assertCount('rows', 1)
            ->assertSee($this->employeeA->employee_no)
            ->assertSet('employeeDetails.employee_no', $this->employeeA->employee_no)
            ->assertSet('employeeDetails.months_shown', '1');

        $headings = $component->get('headings');
        $this->assertContains('Basic salary', $headings);
        $this->assertTrue(
            collect($headings)->contains(fn (string $h) => str_contains(strtolower($h), 'epf') || $h === 'EPF employee'),
            'Expected an EPF deduction column in headings: '.implode(', ', $headings),
        );
    }

    public function test_payslip_list_supports_multi_select_and_view_link(): void
    {
        $this->seedReportContext();
        $this->buildLockedRun();
        $this->actingAs($this->viewer);
        CompanyContext::set($this->company->id);

        $row = $this->row($this->employeeA);

        $component = Livewire::test(PayrollReportsIndex::class)
            ->set('reportType', 'payslips')
            ->set('payRunId', (string) $this->run->id)
            ->assertSee('View payslip')
            ->assertSee('Download selected')
            ->call('selectAllPayslips');

        $this->assertContains((string) $row->id, $component->get('selectedPayslipIds'));

        $component
            ->call('clearPayslipSelection')
            ->assertSet('selectedPayslipIds', []);
    }

    public function test_reports_filter_by_calling_name_and_department(): void
    {
        $this->seedReportContext();
        $this->buildLockedRun();
        $this->employeeA->person->update(['calling_name' => 'Alpha']);
        $this->employeeB->person->update(['calling_name' => 'Bravo']);
        $this->employeeC->person->update(['calling_name' => 'Charlie']);
        $this->actingAs($this->viewer);
        CompanyContext::set($this->company->id);

        $deptA = (int) $this->employeeA->fresh()->currentAssignment()?->org_unit_id;

        $screen = Livewire::test(PayrollReportsIndex::class)
            ->assertSee('Calling name')
            ->assertSee('Department')
            ->assertSee('Emp name')
            ->assertSeeHtml('<select id="departmentId"')
            ->assertDontSeeHtml('id="employeeNo"')
            ->assertSeeHtml('role="combobox"')
            ->set('payRunId', (string) $this->run->id)
            ->set('reportType', 'reconciliation')
            ->set('callingName', 'Alp')
            ->call('runReport')
            ->assertSet('error', null);
        $this->assertReportRowsContain($screen->get('rows'), $this->employeeA->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $this->employeeB->employee_no);
        $screen->set('callingName', '')
            ->set('departmentId', $deptA)
            ->call('runReport')
            ->assertSeeHtml('overflow-auto')
            ->assertSeeHtml('max-h-[70vh]');
        $this->assertReportRowsContain($screen->get('rows'), $this->employeeA->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $this->employeeB->employee_no);
    }

    public function test_allowance_report_requires_allowance_type_before_display(): void
    {
        $this->seedReportContext();
        $this->buildLockedRun();
        $this->actingAs($this->viewer);
        CompanyContext::set($this->company->id);

        Livewire::test(PayrollReportsIndex::class)
            ->set('payRunId', (string) $this->run->id)
            ->set('reportType', 'allowance')
            ->assertSee('Allowance type')
            ->assertSeeHtml('<span class="text-red-500">*</span>')
            ->assertDontSee('Allowance type (required)')
            ->assertSee('Performance allowance')
            ->call('runReport')
            ->assertSet('error', 'Select an allowance type.')
            ->assertSet('reportTitle', '')
            ->assertSee('Select an allowance type.');
    }

    public function test_allowance_report_displays_selected_allowance_type(): void
    {
        $this->seedReportContext();
        $this->buildLockedRun();
        $this->actingAs($this->viewer);
        CompanyContext::set($this->company->id);

        $screen = Livewire::test(PayrollReportsIndex::class)
            ->set('payRunId', (string) $this->run->id)
            ->set('reportType', 'allowance')
            ->set('componentCode', 'PERF')
            ->call('runReport')
            ->assertSet('error', null)
            ->assertSee('Performance allowance');

        $this->assertContains('Allowance type', $screen->get('headings'));
        $this->assertStringContainsString('Performance allowance', (string) $screen->get('reportTitle'));
        $this->assertReportRowsContain($screen->get('rows'), $this->employeeA->employee_no);
        $this->assertReportRowsContain($screen->get('rows'), 'Performance allowance');
        $this->assertReportRowsDoNotContain($screen->get('rows'), $this->employeeB->employee_no);
    }

    public function test_reports_filter_by_emp_name(): void
    {
        $this->seedReportContext();
        $this->buildLockedRun();
        $this->actingAs($this->viewer);
        CompanyContext::set($this->company->id);

        $screen = Livewire::test(PayrollReportsIndex::class)
            ->assertSee('Emp name')
            ->assertDontSeeHtml('id="employeeNo"')
            ->assertSeeHtml('role="combobox"')
            ->assertSeeHtml('Search employee no or name')
            ->assertSeeHtml('<select id="departmentId"')
            ->set('payRunId', (string) $this->run->id)
            ->set('reportType', 'reconciliation')
            ->set('employmentId', $this->employeeA->id)
            ->call('runReport')
            ->assertSet('error', null);
        $this->assertReportRowsContain($screen->get('rows'), $this->employeeA->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $this->employeeB->employee_no);
    }

    /** @param  list<list<mixed>>  $rows */
    private function assertReportRowsContain(array $rows, string $value): void
    {
        $this->assertTrue(
            collect($rows)->flatten()->contains(fn ($cell) => (string) $cell === $value),
            'Expected report rows to contain '.$value,
        );
    }

    /** @param  list<list<mixed>>  $rows */
    private function assertReportRowsDoNotContain(array $rows, string $value): void
    {
        $this->assertFalse(
            collect($rows)->flatten()->contains(fn ($cell) => (string) $cell === $value),
            'Expected report rows not to contain '.$value,
        );
    }
}
