<?php

namespace Modules\Payroll\Support;

use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Models\PayRunLine;

/** Plain-English how-calculated text for a stored pay-run line. Display only. */
final class PayLineExplainer
{
    public function explain(PayRunEmployee $employee, PayRunLine $line): ?string
    {
        if ($line->is_override) {
            return 'Manual override = '.$this->money((string) $line->amount);
        }

        return match ($line->code) {
            'BASIC' => $this->basic($employee, $line),
            'OT', 'SUPER_OT' => $this->ot($line),
            'EXTRA_DAY' => $this->extraDay($line),
            'ATT_ALLOW' => $this->attendance($employee, $line),
            'LATE' => $this->late($employee, $line),
            'ABSENCE' => 'Absence deduction '.$this->money((string) $line->amount),
            'HOLIDAY_WORK' => 'Holiday work '.$this->money((string) $line->amount),
            'EPF_EE', 'EPF_ER', 'ETF_ER' => $this->statutory($employee, $line),
            default => $this->defaultLine($line),
        };
    }

    private function basic(PayRunEmployee $employee, PayRunLine $line): string
    {
        $rate = $this->money((string) ($line->rate ?? $employee->basic_salary));
        $qty = $this->money((string) ($line->quantity ?? $employee->credited_days));
        $expected = $this->days1((string) $employee->expected_days);
        $credited = $this->money((string) $employee->credited_days);
        $amount = $this->money((string) $line->amount);
        $absent = $this->money((string) $employee->nopay_days);

        $absence = $this->absenceExplanation($rate, $absent, $amount);
        if ($absence !== null) {
            return $absence;
        }

        if (bccomp((string) $employee->credited_days, (string) $employee->expected_days, 2) < 0
            && bccomp($amount, $rate, 2) < 0) {
            return $rate.' × '.$qty.' ÷ '.$expected.' = '.$amount;
        }

        return 'Full basic '.$rate.' (credited days '.$credited.' at or above expected '.$expected.')';
    }

    private function absenceExplanation(string $basic, string $absent, string $amount): ?string
    {
        if (bccomp($absent, '0.00', 2) <= 0 || bccomp($amount, $basic, 2) >= 0) {
            return null;
        }

        $basicCents = Money::toCents($basic);
        $absentHundredths = Money::toHundredths($absent);
        $amountCents = Money::toCents($amount);

        foreach ([26, 30] as $divisor) {
            $deduction = min($basicCents, Money::ratio($basicCents, $absentHundredths, $divisor * 100));
            if (max(0, $basicCents - $deduction) === $amountCents) {
                return $basic.' - ('.$basic.' ÷ '.$divisor.' × '.$absent.') = '.$amount;
            }
        }

        return null;
    }

    private function ot(PayRunLine $line): ?string
    {
        if ($line->quantity === null || $line->rate === null) {
            return null;
        }

        return $this->money((string) $line->rate).' × '.$this->money((string) $line->quantity).' hours = '.$this->money((string) $line->amount);
    }

    private function extraDay(PayRunLine $line): string
    {
        $qty = $line->quantity !== null ? $this->money((string) $line->quantity) : '0.00';

        return 'Extra days '.$qty.' = '.$this->money((string) $line->amount);
    }

    private function attendance(PayRunEmployee $employee, PayRunLine $line): string
    {
        $tier = $employee->attendance_tier_code !== null && $employee->attendance_tier_code !== ''
            ? (string) $employee->attendance_tier_code
            : 'none';

        return 'Tier '.$tier.'; credited '.$this->money((string) $employee->credited_days)
            .' / expected '.$this->days1((string) $employee->expected_days)
            .' = '.$this->money((string) $line->amount);
    }

    private function late(PayRunEmployee $employee, PayRunLine $line): string
    {
        return ((int) $employee->late_minutes_chargeable).' chargeable late minutes on basic '
            .$this->money((string) $employee->basic_salary)
            .' = '.$this->money((string) $line->amount);
    }

    private function statutory(PayRunEmployee $employee, PayRunLine $line): string
    {
        return $this->money((string) $line->amount).' on EPF base '.$this->money((string) $employee->epf_base);
    }

    private function defaultLine(PayRunLine $line): ?string
    {
        if ($line->quantity === null || $line->rate === null) {
            return null;
        }

        return $this->money((string) $line->rate).' × '.$this->money((string) $line->quantity)
            .' = '.$this->money((string) $line->amount);
    }

    private function money(string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function days1(string $value): string
    {
        return number_format((float) $value, 1, '.', '');
    }
}
