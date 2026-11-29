<?php

namespace Modules\Payroll\Exports;

use App\Support\Company\CompanyContext;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;

final class PayEntriesTemplateExport implements FromArray, WithHeadings
{
    /** @return list<string> */
    public static function columnHeadings(): array
    {
        return [
            'Emp no',
            'Name',
            'Amount',
        ];
    }

    public function headings(): array
    {
        return self::columnHeadings();
    }

    public function array(): array
    {
        $companyId = CompanyContext::id();
        if ($companyId === null) {
            return [];
        }

        return Employment::query()
            ->where('company_id', $companyId)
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
