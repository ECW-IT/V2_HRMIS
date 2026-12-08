<?php

namespace Modules\Payroll\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Payroll\Exceptions\InvalidPayRunAction;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Reports\ReportAccess;
use Modules\Payroll\Services\PayslipService;
use Symfony\Component\HttpFoundation\Response;

final class PayslipBatchController
{
    public function __invoke(
        Request $request,
        PayRun $run,
        PayslipService $payslips,
        ReportAccess $access,
    ): Response {
        abort_unless($request->user()?->can('payroll.export'), 403);
        abort_unless($access->canAccessCompany($request->user(), (int) $run->company_id), 403);

        $ids = $request->input('ids', []);
        if (! is_array($ids)) {
            $ids = [];
        }

        try {
            $pdf = $payslips->pdfForSelected($run, $ids);
        } catch (InvalidPayRunAction $e) {
            abort(422, $e->getMessage());
        }

        $period = $run->payPeriod;
        $filename = sprintf(
            'payslips-%04d-%02d.pdf',
            (int) $period->year,
            (int) $period->month,
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
