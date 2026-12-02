<?php

namespace Modules\Payroll\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Modules\Payroll\Models\SalaryAdvanceGroup;
use Modules\Payroll\Services\AdvanceGroupService;

final class AdvanceGroupExport implements FromArray, WithHeadings
{
    /**
     * @param  list<array{
     *   employee_no: string,
     *   employee_name: string,
     *   amount: string,
     *   last_month_gross: ?string,
     *   net_salary: ?string,
     *   now_earning: ?string,
     *   suggest: ?string
     * }>  $rows
     */
    public function __construct(private readonly array $rows) {}

    public static function fromGroup(int $groupId): self
    {
        $group = SalaryAdvanceGroup::query()->findOrFail($groupId);
        $lines = app(AdvanceGroupService::class)->linesWithFixtures($group);

        return new self(array_map(static fn (array $line): array => [
            'employee_no' => $line['employee_no'],
            'employee_name' => $line['employee_name'],
            'amount' => $line['amount'],
            'last_month_gross' => $line['last_month_gross'],
            'net_salary' => $line['net_salary'],
            'now_earning' => $line['now_earning'],
            'suggest' => $line['suggest'],
        ], $lines));
    }

    public function headings(): array
    {
        return [
            'Emp no',
            'Emp name',
            'Request amount',
            'Last month gross',
            'Net salary',
            'Now earning',
            'Suggest advance amount',
        ];
    }

    public function array(): array
    {
        return array_map(static fn (array $row): array => [
            $row['employee_no'],
            $row['employee_name'],
            $row['amount'],
            $row['last_month_gross'] ?? '',
            $row['net_salary'] ?? '',
            $row['now_earning'] ?? '',
            $row['suggest'] ?? '',
        ], $this->rows);
    }
}
