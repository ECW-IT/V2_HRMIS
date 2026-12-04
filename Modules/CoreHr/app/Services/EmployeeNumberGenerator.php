<?php

namespace Modules\CoreHr\Services;

use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\Company;

final class EmployeeNumberGenerator
{
    /**
     * Call it inside the caller's DB transaction, so the number and the row that uses it commit together.
     * Locks the company row FOR UPDATE, builds prefix + str_pad(seq, padding, '0', STR_PAD_LEFT),
     * skips forward while $isTaken($candidate) is true, stores next_employee_seq = used seq + 1, returns the number.
     * Sequence starts at max(company counter, largest matching employee_no in the table + 1).
     */
    public function next(Company $company, ?\Closure $isTaken = null): string
    {
        $locked = Company::query()
            ->whereKey($company->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $prefix = rtrim((string) $locked->employee_no_prefix);
        $padding = (int) $locked->employee_no_padding;
        $seq = $this->resolvedSequence($locked);

        do {
            $candidate = $this->format($prefix, $seq, $padding);
            $taken = $isTaken !== null && $isTaken($candidate);
            if ($taken) {
                $seq++;
            }
        } while ($taken);

        $locked->forceFill(['next_employee_seq' => $seq + 1])->save();

        return $candidate;
    }

    /** Preview of the next employee number without locking or consuming the sequence. */
    public function peek(Company $company): string
    {
        $prefix = rtrim((string) $company->employee_no_prefix);
        $padding = (int) $company->employee_no_padding;
        $seq = $this->resolvedSequence($company);

        return $this->format($prefix, $seq, $padding);
    }

    /** Prefix + space + zero-padded sequence, e.g. ECW + 7 → ECW 007. */
    private function format(string $prefix, int $seq, int $padding): string
    {
        $number = str_pad((string) $seq, $padding, '0', STR_PAD_LEFT);

        return $prefix === '' ? $number : $prefix.' '.$number;
    }

    /** Upper-case; remove spaces, underscores, hyphens and dots. */
    public static function normalise(string $raw): string
    {
        $upper = mb_strtoupper($raw);

        return str_replace([' ', '_', '-', '.'], '', $upper);
    }

    /** Trailing digits of a normalised number as int, or null when there are none. 'ECW035' -> 35. */
    public static function sequenceOf(string $normalised): ?int
    {
        if (! preg_match('/(\d+)$/', $normalised, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /** Next sequence: company counter or largest stored number for this company prefix + 1, whichever is higher. */
    private function resolvedSequence(Company $company): int
    {
        $fromCounter = max(1, (int) $company->next_employee_seq);
        $fromTable = $this->highestStoredSequence($company) + 1;

        return max($fromCounter, $fromTable);
    }

    private function highestStoredSequence(Company $company): int
    {
        $prefix = rtrim((string) $company->employee_no_prefix);

        $numbers = Employment::query()
            ->where('company_id', $company->id)
            ->when($prefix !== '', fn ($q) => $q->where('employee_no', 'like', $prefix.'%'))
            ->pluck('employee_no');

        $max = 0;
        foreach ($numbers as $employeeNo) {
            $normalised = self::normalise((string) $employeeNo);
            if ($prefix !== '' && ! str_starts_with($normalised, self::normalise($prefix))) {
                continue;
            }
            $seq = self::sequenceOf($normalised);
            if ($seq !== null && $seq > $max) {
                $max = $seq;
            }
        }

        return $max;
    }
}
