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
            ->assertSee('Pay slips');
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
}
