<?php

namespace Modules\CoreHr\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

final class HrReportExport implements FromArray, WithColumnFormatting, WithHeadings, WithTitle
{
    /** @var list<list<mixed>> */
    private array $normalizedRows;

    /** @var array<string, string> */
    private array $formats = [];

    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    public function __construct(
        private readonly string $title,
        private readonly array $headings,
        array $rows,
    ) {
        $this->normalizedRows = [];
        $numericColumns = [];

        foreach ($rows as $row) {
            $line = [];
            foreach (array_values($row) as $index => $cell) {
                $value = $this->toExcelValue($cell);
                if (is_int($value) || is_float($value)) {
                    $numericColumns[$index] = true;
                }
                $line[] = $value;
            }
            $this->normalizedRows[] = $line;
        }

        foreach (array_keys($numericColumns) as $index) {
            $this->formats[Coordinate::stringFromColumnIndex($index + 1)]
                = NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1;
        }
    }

    public function array(): array
    {
        return $this->normalizedRows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        return mb_substr($this->title, 0, 31);
    }

    public function columnFormats(): array
    {
        return $this->formats;
    }

    private function toExcelValue(mixed $cell): mixed
    {
        if ($cell === null || $cell === '') {
            return $cell;
        }

        if (is_int($cell) || is_float($cell)) {
            return $cell;
        }

        if (! is_string($cell)) {
            return $cell;
        }

        $trimmed = trim($cell);
        if ($trimmed === '' || $trimmed === '—') {
            return $cell;
        }

        // Amounts / decimals only (keeps NIC and other plain digit codes as text).
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $trimmed) === 1
            || preg_match('/^-?\d+\.\d+$/', $trimmed) === 1) {
            return (float) str_replace(',', '', $trimmed);
        }

        return $cell;
    }
}
