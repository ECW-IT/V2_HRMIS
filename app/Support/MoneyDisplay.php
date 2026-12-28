<?php

namespace App\Support;

final class MoneyDisplay
{
    /** Format a monetary value for display, preserving empty values and invalid input. */
    public static function format(mixed $value): mixed
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return $value;
        }

        $plain = trim((string) $value);
        if (preg_match('/^[+-]?\d{1,3}(,\d{3})+(\.\d+)?$/', $plain) === 1) {
            $plain = str_replace(',', '', $plain);
        }

        if (preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $plain) !== 1) {
            return $value;
        }

        $formatted = number_format((float) $plain, 2, '.', ',');

        return $formatted === '-0.00' ? '0.00' : $formatted;
    }

    public static function isMoneyField(string|int $field): bool
    {
        $key = strtolower(trim(preg_replace('/[\s-]+/', '_', (string) $field) ?? ''));

        if (in_array($key, [
            'basic', 'basic_pay', 'gross', 'gross_sheet1', 'gross_sheet2',
            'net', 'net_pay', 'deductions', 'total_deductions', 'earnings',
            'total_earnings', 'epf_base', 'epf_ee', 'epf_er', 'etf_er',
            'epf_employee', 'epf_employer', 'etf_employer', 'tax', 'apit',
            'ot_rate', 'super_ot_rate', 'fixed_ot_rate', 'per_day_rate',
            'last_month_gross', 'now_earning', 'carried_forward',
            'carried_forward_in', 'carried_forward_out', 'outstanding',
            'principal', 'performance_allowance', 'travel_allowance',
        ], true)) {
            return true;
        }

        return $key === 'amount'
            || str_ends_with($key, '_amount')
            || $key === 'salary'
            || str_ends_with($key, '_salary');
    }

    public static function field(string|int $field, mixed $value): mixed
    {
        return self::isMoneyField($field) ? self::format($value) : $value;
    }
}
