<?php

namespace Modules\Payroll\Reports;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunEmployee;

final class PayRunSummaryReport
{
    public function __construct(private readonly ReportAccess $access) {}

    public function build(PayRun $run, string $callingName = '', ?int $departmentId = null, string $employeeNo = '', string|int|null $employmentId = null): array
    {
        $user = Auth::user();
        $this->access->assertCanView($run, $user);
        $this->access->assertDraftable($run);

        $employees = $this->access->okEmployees($run, null, $callingName, $departmentId, $employeeNo, $employmentId);
        $employees->loadMissing('orgUnit');

        $componentCodes = $this->nonZeroCodes($employees);
        $catalogue = PayComponent::query()->whereIn('code', $componentCodes)->get()->keyBy('code');

        $earningColumns = [];
        $deductionColumns = [];

        foreach ($catalogue->sortBy(fn (PayComponent $c) => sprintf('%06d', (int) $c->display_order)) as $c) {
            if ($c->kind === ComponentKind::DEDUCTION) {
                $deductionColumns[$c->code] = $c->name;

                continue;
            }

            if ($c->kind === ComponentKind::EARNING) {
                $earningColumns[$c->code] = $c->name;
            }
        }

        $allComponentColumns = $earningColumns + $deductionColumns;

        $rows = [];
        $totals = [
            'gross' => '0.00',
            'total_deductions' => '0.00',
            'net_pay' => '0.00',
        ];
        foreach ($allComponentColumns as $code => $_) {
            $totals[$code] = '0.00';
        }

        foreach ($employees as $employee) {
            $gross = bcadd((string) $employee->gross_sheet1, (string) $employee->gross_sheet2, 2);
            $epfNo = trim((string) ($employee->epf_no ?? ''));
            $department = trim((string) ($employee->orgUnit?->name ?? ''));

            $row = [
                'employee_no' => $employee->employee_no,
                'name' => $employee->name,
                'department' => $department !== '' ? $department : '—',
                'epf_no' => $epfNo !== '' ? $epfNo : '—',
            ];

            foreach ($allComponentColumns as $code => $_) {
                $amount = $this->access->lineAmount($employee, $code);
                $row[$code] = $amount;
                $totals[$code] = bcadd($totals[$code], $amount, 2);
            }

            $row['gross'] = $this->access->money($gross);
            $row['total_deductions'] = $this->access->money((string) $employee->total_deductions);
            $row['net_pay'] = $this->access->money((string) $employee->net_pay);

            $totals['gross'] = bcadd($totals['gross'], $row['gross'], 2);
            $totals['total_deductions'] = bcadd($totals['total_deductions'], $row['total_deductions'], 2);
            $totals['net_pay'] = bcadd($totals['net_pay'], $row['net_pay'], 2);

            $rows[] = $row;
        }

        foreach ($totals as $key => $value) {
            $totals[$key] = $this->access->money($value);
        }

        $period = $run->relationLoaded('payPeriod') ? $run->payPeriod : $run->payPeriod()->first();
        $label = sprintf('Pay run summary — %04d-%02d', (int) $period->year, (int) $period->month);

        return [
            'title' => $label.$this->access->draftSuffix($run),
            'earning_columns' => $earningColumns,
            'allowance_columns' => [],
            'deduction_columns' => $deductionColumns,
            'columns' => $allComponentColumns,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /** @param  Collection<int, PayRunEmployee>  $employees */
    private function nonZeroCodes(Collection $employees): array
    {
        $codes = [];
        foreach ($employees as $employee) {
            foreach ($employee->lines as $line) {
                if ($line->kind === ComponentKind::EMPLOYER || $line->kind === ComponentKind::INFORMATION) {
                    continue;
                }
                if ($line->kind !== ComponentKind::EARNING && $line->kind !== ComponentKind::DEDUCTION) {
                    continue;
                }
                if (bccomp((string) $line->amount, '0.00', 2) === 0) {
                    continue;
                }
                $codes[$line->code] = true;
            }
        }

        return array_keys($codes);
    }
}
