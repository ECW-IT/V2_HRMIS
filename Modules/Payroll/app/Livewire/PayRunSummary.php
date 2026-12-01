<?php

namespace Modules\Payroll\Livewire;

use App\Support\Company\CompanyContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Payroll\Exceptions\ReportNotAvailable;
use Modules\Payroll\Exports\PayRunSummaryExport;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Reports\PayRunSummaryReport;
use Modules\Payroll\Reports\ReportAccess;
use Modules\Payroll\Support\PayrollNav;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayRunSummary extends Component
{
    public PayRun $run;

    public function mount(PayRun $run): void
    {
        abort_unless(PayrollNav::canSeePayRuns(), 403);
        CompanyContext::ensureSoleSelected();
        $this->run = $run->loadMissing('payPeriod');
    }

    public function downloadExcel(PayRunSummaryReport $report, ReportAccess $access): BinaryFileResponse
    {
        abort_unless(PayrollNav::canSeePayRuns(), 403);
        abort_unless(auth()->user()?->can('payroll.export') ?? false, 403);
        $access->assertCanExport($this->run, auth()->user());

        $data = $report->build($this->run);
        $period = $this->run->payPeriod;
        $filename = sprintf('pay-run-summary-%04d-%02d.xlsx', (int) $period->year, (int) $period->month);

        return Excel::download(new PayRunSummaryExport($data), $filename);
    }

    public function render(PayRunSummaryReport $report): View
    {
        abort_unless(PayrollNav::canSeePayRuns(), 403);

        $this->run = $this->run->fresh(['payPeriod']) ?? $this->run;
        $error = null;
        $data = [
            'title' => 'Pay run summary',
            'earning_columns' => [],
            'allowance_columns' => [],
            'deduction_columns' => [],
            'columns' => [],
            'rows' => [],
            'totals' => null,
        ];

        try {
            $data = $report->build($this->run);
        } catch (ReportNotAvailable $e) {
            $error = $e->getMessage();
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        return view('payroll::livewire.pay-run-summary', [
            'run' => $this->run,
            'report' => $data,
            'error' => $error,
            'canExport' => auth()->user()?->can('payroll.export') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Pay run summary',
            'moduleNav' => PayrollNav::items('pay-runs'),
        ]);
    }
}
