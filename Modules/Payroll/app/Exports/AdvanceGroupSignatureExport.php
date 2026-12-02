<?php

namespace Modules\Payroll\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Modules\Payroll\Models\SalaryAdvanceGroup;
use Modules\Payroll\Services\AdvanceGroupService;

final class AdvanceGroupSignatureExport implements FromArray, WithHeadings
{
    /** @param  list<array{employee_name: string, employee_no: string, amount: string}>  $rows */
    public function __construct(private readonly array $rows) {}

    public static function fromGroup(int $groupId): self
    {
        $group = SalaryAdvanceGroup::query()->findOrFail($groupId);
        $lines = app(AdvanceGroupService::class)->linesWithFixtures($group);

        return new self(array_map(static fn (array $line): array => [
            'employee_name' => $line['employee_name'],
            'employee_no' => $line['employee_no'],
            'amount' => $line['amount'],
        ], $lines));
    }

    public function headings(): array
    {
        return [
            'Emp name',
            'Emp no',
            'Amount',
        ];
    }

    public function array(): array
    {
        return array_map(static fn (array $row): array => [
            $row['employee_name'],
            $row['employee_no'],
            $row['amount'],
        ], $this->rows);
    }
}
