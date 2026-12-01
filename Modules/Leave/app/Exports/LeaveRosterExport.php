<?php

namespace Modules\Leave\Exports;

use Maatwebsite\Excel\Concerns\FromArray;

final class LeaveRosterExport implements FromArray
{
    /**
     * @param  array{
     *     month_label: string,
     *     days_in_month: int,
     *     groups: list<array{
     *         name: string,
     *         employees: list<array{
     *             employee_no: string,
     *             name: string,
     *             days: array<int, list<string>>,
     *             leave_count: float
     *         }>
     *     }>
     * }  $roster
     */
    public function __construct(private readonly array $roster) {}

    /** @return list<list<string|float|int>> */
    public function array(): array
    {
        $daysInMonth = (int) $this->roster['days_in_month'];
        $rows = [];
        $rows[] = ['Leave roster — '.$this->roster['month_label']];
        $rows[] = [];

        $header = ['Emp Code', 'Employee'];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $header[] = (string) $day;
        }
        $header[] = 'Leave Count';

        foreach ($this->roster['groups'] as $group) {
            $rows[] = [$group['name']];
            $rows[] = $header;
            foreach ($group['employees'] as $employee) {
                $line = [
                    $employee['employee_no'],
                    $employee['name'],
                ];
                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $codes = $employee['days'][$day] ?? [];
                    $line[] = implode(' ', $codes);
                }
                $line[] = $employee['leave_count'];
                $rows[] = $line;
            }
            $rows[] = [];
        }

        return $rows;
    }
}
