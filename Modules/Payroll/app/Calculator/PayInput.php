<?php

namespace Modules\Payroll\Calculator;

use Modules\Payroll\Enums\ExtraDayMethod;
use Modules\Payroll\Rules\PayRules;

final readonly class PayInput
{
    /**
     * @param  array<string, ComponentSpec>  $components
     * @param  list<PayItem>  $items
     * @param  list<PayItem>  $advances
     * @param  list<PayItem>  $loanInstalments
     * @param  array<string, string>  $overrides
     */
    public function __construct(
        public string $basicSalary,
        public string $expectedDays,
        public string $creditedDays,
        public string $extraDays,
        public int $lateMinutesChargeable,
        public int $otMinutes,
        public bool $epfLiable,
        public string $otRate,
        public ?ExtraDayMethod $extraDayMethod,
        public ?TierSpec $tier,
        public PayRules $rules,
        public array $components,
        public array $items,
        public string $carriedForwardIn,
        public array $advances,
        public array $loanInstalments,
        public array $overrides = [],
        public string $packageAmount = '0.00',
        public string $fixedPackageAmount = '0.00',
        public string $absentDays = '0.00',
        public string $holidayDaysWorked = '0.00',
        public bool $hasEpfNumber = false,
        public int $superOtMinutes = 0,
        public string $superOtRate = '0.00',
    ) {}
}
