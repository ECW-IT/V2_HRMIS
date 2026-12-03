<?php

namespace Modules\Payroll\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Modules\Payroll\Models\Loan;

final class LoansExport implements FromArray, WithHeadings
{
    /** @param  Collection<int, Loan>  $loans */
    public function __construct(private readonly Collection $loans) {}

    public function headings(): array
    {
        return [
            'No.',
            'Emp no',
            'Emp name',
            'Loan no',
            'Loan type',
            'Loan amount',
            'Pending amount',
            'Pending instalments',
            'Instalments',
            'First month',
            'Status',
            'Paid on',
        ];
    }

    public function array(): array
    {
        return $this->loans->values()->map(fn (Loan $loan, int $index) => [
            $index + 1,
            $loan->employment?->employee_no ?? '',
            $loan->employment?->person?->name_with_initials ?? '',
            $loan->loan_no,
            $loan->loanType?->code ?? '',
            (string) $loan->amount,
            number_format((float) ($loan->pending_amount ?? 0), 2, '.', ''),
            (int) ($loan->pending_instalments ?? 0),
            (int) $loan->instalments,
            $loan->first_month?->toDateString() ?? '',
            $loan->status->value,
            $loan->paid_on?->toDateString() ?? '',
        ])->all();
    }
}
