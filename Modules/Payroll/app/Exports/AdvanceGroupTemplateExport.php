<?php

namespace Modules\Payroll\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Models\SalaryAdvanceGroup;

final class AdvanceGroupTemplateExport implements FromArray, WithHeadings
{
    public function __construct(private readonly SalaryAdvanceGroup $group) {}

    /** @return list<string> */
    public static function columnHeadings(): array
    {
        return [
            'Emp no',
            'Emp name',
            'Amount',
        ];
    }

    public function headings(): array
    {
        return self::columnHeadings();
    }

    public function array(): array
    {
        return Employment::query()
            ->where('company_id', $this->group->company_id)
            ->where('status', EmploymentStatus::ACTIVE)
            ->where('payroll_active', true)
            ->with('person')
            ->orderBy('employee_no')
            ->get()
            ->map(static fn (Employment $employment): array => [
                $employment->employee_no,
                $employment->person?->name_with_initials ?? '',
                '',
            ])
            ->all();
    }
}
