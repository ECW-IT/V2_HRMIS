<?php

namespace Modules\Payroll\Rules;

final readonly class PayRules
{
    /**
     * @param  list<array{width: ?string, percent: string}>  $taxSlabs
     */
    public function __construct(
        public string $epfEmployeePercent,
        public string $epfEmployerPercent,
        public string $etfPercent,
        public array $taxSlabs,
        public int $lateDivisor,
        public string $attendanceMinOffset,
        public string $attendanceMaxOffset,
        public int $hoursPerMonth,
        public int $hoursPerDay,
        public string $otMultiplier,
        public bool $usePayGroup = false,
        public bool $useExtraDayPayGroup = false,
        public string $minFullDays = '25.00',
        public int $absenceDivisor = 30,
        public int $extraDayDivisor = 30,
        public string $extraDayMultiplier = '1.50',
        public bool $extraDayEpfLiable = false,
        public ?string $bonusPackageLimit = null,
        public ?int $lateDayDivisor = null,
        public ?int $lateHoursPerDay = null,
        public ?int $lateHoursPerMonth = null,
        public int $lateCapMinutes = 120,
        public int $lateGraceMinutes = 0,
        public int $holidayWorkDivisor = 30,
        public int $otHoursDivisor = 240,
        public int $otGraceMinutes = 30,
        public int $halfDayLateMinutes = 120,
    ) {}
}
