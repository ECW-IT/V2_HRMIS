<?php

namespace Modules\Payroll\Calculator;

final readonly class TierSpec
{
    public function __construct(
        public string $baseAmount,
        public string $perDayRate,
        public string $deductPerAbsentDay = '0.00',
        public string $maxAbsentDays = '3.00',
    ) {}
}
