<?php

namespace Modules\Payroll\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

final class PayRunSummaryExport implements FromArray, WithHeadings
{
    /**
     * @param  array{
     *     earning_columns: array<string, string>,
     *     deduction_columns: array<string, string>,
     *     rows: list<array<string, mixed>>
     * }  $report
     */
    public function __construct(private readonly array $report) {}

    public function headings(): array
    {
        $heads = ['Emp no.', 'Name', 'Department', 'EPF no.'];
        foreach ($this->report['earning_columns'] as $name) {
            $heads[] = $name;
        }
        $heads[] = 'Gross salary';
        foreach ($this->report['deduction_columns'] as $name) {
            $heads[] = $name;
        }

        return array_merge($heads, ['Deductions', 'Net salary']);
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->report['rows'] as $row) {
            $line = [
                $row['employee_no'],
                $row['name'],
                $row['department'],
                $row['epf_no'],
            ];
            foreach ($this->report['earning_columns'] as $code => $_) {
                $line[] = $row[$code] ?? '0.00';
            }
            $line[] = $row['gross'];
            foreach ($this->report['deduction_columns'] as $code => $_) {
                $line[] = $row[$code] ?? '0.00';
            }
            $line[] = $row['total_deductions'];
            $line[] = $row['net_pay'];
            $rows[] = $line;
        }

        return $rows;
    }
}
