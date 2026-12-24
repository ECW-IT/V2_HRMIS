<?php

namespace Modules\CoreHr\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

final class EmployeeFieldImport implements ToCollection, WithCalculatedFormulas, WithHeadingRow
{
    /** @var list<array{row: int, employee_no: string, value: string}> */
    public array $rows = [];

    public function collection(Collection $collection): void
    {
        foreach ($collection as $index => $row) {
            $data = [];
            foreach ($row->toArray() as $key => $value) {
                $data[(string) $key] = $this->cellToString($value);
            }

            if ($this->isEmpty($data)) {
                continue;
            }

            $this->rows[] = [
                'row' => $index + 2,
                'employee_no' => $this->employeeNo($data),
                'value' => $this->fieldValue($data),
            ];
        }
    }

    /** @param  array<string, string>  $data */
    private function employeeNo(array $data): string
    {
        foreach (['emp_no', 'employee_no', 'employee_number', 'empno'] as $key) {
            if (isset($data[$key]) && trim($data[$key]) !== '') {
                return trim($data[$key]);
            }
        }

        $first = reset($data);

        return is_string($first) ? trim($first) : '';
    }

    /** @param  array<string, string>  $data */
    private function fieldValue(array $data): string
    {
        foreach (['data', 'amount'] as $key) {
            if (array_key_exists($key, $data)) {
                return trim($data[$key]);
            }
        }

        $values = array_values($data);

        return trim((string) ($values[2] ?? $values[count($values) - 1] ?? ''));
    }

    /** @param  array<string, string>  $data */
    private function isEmpty(array $data): bool
    {
        foreach ($data as $value) {
            if (trim($value) !== '') {
                return false;
            }
        }

        return true;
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
