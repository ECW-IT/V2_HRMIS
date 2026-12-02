<?php

namespace Modules\Payroll\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

final class AdvanceGroupImport implements ToCollection, WithHeadingRow
{
    /** @var list<array{row: int, employee_no: string, name: ?string, amount: ?string}> */
    public array $rows = [];

    public function collection(Collection $collection): void
    {
        foreach ($collection as $index => $row) {
            $rowNumber = $index + 2;
            $data = $row instanceof Collection ? $row->toArray() : (array) $row;

            $employeeNo = $this->cellToString(
                $data['emp_no']
                ?? $data['employee_no']
                ?? $data['employee_number']
                ?? ''
            );
            $name = $this->nullableCell(
                $data['emp_name']
                ?? $data['name']
                ?? $data['employee_name']
                ?? null
            );
            $amount = $this->nullableCell($data['amount'] ?? null);

            if ($employeeNo === '' && $name === null && $amount === null) {
                continue;
            }

            $this->rows[] = [
                'row' => $rowNumber,
                'employee_no' => $employeeNo,
                'name' => $name,
                'amount' => $amount,
            ];
        }
    }

    private function nullableCell(mixed $value): ?string
    {
        $trimmed = $this->cellToString($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function cellToString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value) || is_int($value)) {
            if (fmod((float) $value, 1.0) === 0.0) {
                return (string) (int) $value;
            }

            return rtrim(rtrim(sprintf('%.8F', $value), '0'), '.');
        }

        return trim((string) $value);
    }
}
