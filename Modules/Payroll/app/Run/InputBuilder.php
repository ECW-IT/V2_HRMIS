<?php

namespace Modules\Payroll\Run;

use Carbon\CarbonImmutable;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Attendance\Models\Timecard;
use Modules\Calendar\Enums\HolidayKind;
use Modules\Calendar\Models\Holiday;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Services\BankAccountService;
use Modules\Payroll\Calculator\ComponentSpec;
use Modules\Payroll\Calculator\PayInput;
use Modules\Payroll\Calculator\PayItem;
use Modules\Payroll\Calculator\TierSpec;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Enums\OverrideStatus;
use Modules\Payroll\Exceptions\PayCalculationError;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunOverride;
use Modules\Payroll\Rules\PayRules;
use Modules\Payroll\Services\AdvanceService;
use Modules\Payroll\Services\ArrearsService;
use Modules\Payroll\Services\CompensationService;
use Modules\Payroll\Services\LoanService;
use Modules\Payroll\Services\PayEntryService;
use Modules\Payroll\Services\PayRateService;
use Modules\Payroll\Services\PayRuleService;
use Modules\Payroll\Support\Money;

final class InputBuilder
{
    public function __construct(
        private readonly CompensationService $compensation,
        private readonly PayRuleService $payRules,
        private readonly PayEntryService $payEntries,
        private readonly ArrearsService $arrears,
        private readonly AdvanceService $advances,
        private readonly LoanService $loans,
        private readonly BankAccountService $banks,
        private readonly PayRateService $payRates,
    ) {}

    /**
     * @param  array<string, ComponentSpec>  $components
     * @return array{input: PayInput, snapshot: array<string, mixed>}
     */
    public function build(PeriodTimeSummary $s, PayRun $run, PayRules $rules, array $components): array
    {
        return $this->buildForPeriod(
            $s,
            $run->payPeriod,
            $rules,
            $components,
            $this->activeOverrides($run, (int) $s->employment_id),
            null,
            true,
        );
    }

    /**
     * Provisional pay input for a period (no pay-run overrides).
     * Deducts PAID unrecovered and APPROVED advances.
     * Optionally excludes advances belonging to an advance group.
     *
     * @param  array<string, ComponentSpec>  $components
     */
    public function buildProvisional(
        PeriodTimeSummary $s,
        PayPeriod $period,
        PayRules $rules,
        array $components,
        ?int $excludeAdvanceGroupId = null,
    ): PayInput {
        return $this->buildForPeriod($s, $period, $rules, $components, [], $excludeAdvanceGroupId, true)['input'];
    }

    /**
     * @param  array<string, ComponentSpec>  $components
     * @param  array<string, string>  $overrides
     * @return array{input: PayInput, snapshot: array<string, mixed>}
     */
    private function buildForPeriod(
        PeriodTimeSummary $s,
        PayPeriod $period,
        PayRules $rules,
        array $components,
        array $overrides,
        ?int $excludeAdvanceGroupId,
        bool $includeApprovedAdvances = false,
    ): array {
        $employment = Employment::query()->with('person')->findOrFail($s->employment_id);
        $lookup = $this->lookupDate($employment, $period->end_date->toDateString());
        $company = $employment->company ?? $employment->company()->first();
        if ($company !== null) {
            $rules = $this->payRules->rulesForEmployment($company, $employment, $lookup);
        }

        $comp = $this->compensation->on($employment, $lookup);
        if ($comp === null) {
            throw new PayCalculationError('No compensation on '.$lookup.'.');
        }

        $basic = $this->money($comp->basic_salary);
        $otRate = $this->otRate($comp, $rules);
        $categoryId = $s->employee_category_id !== null ? (int) $s->employee_category_id : 0;
        $extraDayMethod = $categoryId === 0 ? null : $this->payRules->extraDayMethod($categoryId, $lookup);

        $tier = null;
        $tierCode = $comp->attendance_tier_code;
        if ($tierCode !== null && $tierCode !== '') {
            $tierRow = $this->payRules->tier((string) $tierCode, $lookup);
            if ($tierRow !== null) {
                $tier = new TierSpec(
                    $this->money($tierRow->base_amount),
                    $this->money($tierRow->per_day_rate),
                    $this->money($tierRow->per_day_rate),
                    $this->money($tierRow->max_absent_days ?? 3),
                );
            }
        }

        $items = $this->buildItems($employment, $period, $lookup);
        $advanceItems = $this->advanceItems(
            (int) $employment->id,
            $period,
            $excludeAdvanceGroupId,
            $includeApprovedAdvances,
        );
        $loanItems = $this->loanItems((int) $employment->id, $period);
        $cfIn = $this->arrears->balance((int) $employment->id);

        $assignment = $employment->assignmentOn($lookup);
        $bank = $this->banks->on($employment, $lookup);

        $expected = $this->qty($s->expected_days);
        $credited = $this->qty($s->credited_days);
        $extra = $this->qty($s->extra_days);
        $nopay = $this->qty($s->nopay_days);
        $late = (int) $s->late_minutes_chargeable;
        $otMinutes = (int) $s->ot_normal_minutes;
        $superOtMinutes = (int) ($s->super_ot_minutes ?? 0);
        $superOtRate = $comp->super_ot_rate !== null ? $this->money($comp->super_ot_rate) : '0.00';
        [$package, $fixedPackage] = $this->packageTotals($employment, $lookup, $basic, $components);
        $holidayDays = $this->mercantileHolidayDaysWorked($employment, $period);
        $hasEpfNumber = $employment->epf_no !== null && trim((string) $employment->epf_no) !== '';

        $input = new PayInput(
            basicSalary: $basic,
            expectedDays: $expected,
            creditedDays: $credited,
            extraDays: $extra,
            lateMinutesChargeable: $late,
            otMinutes: $otMinutes,
            epfLiable: (bool) $employment->epf_liable,
            otRate: $otRate,
            extraDayMethod: $extraDayMethod,
            tier: $tier,
            rules: $rules,
            components: $components,
            items: $items,
            carriedForwardIn: $cfIn,
            advances: $advanceItems,
            loanInstalments: $loanItems,
            overrides: $overrides,
            packageAmount: $package,
            fixedPackageAmount: $fixedPackage,
            absentDays: $nopay,
            holidayDaysWorked: $holidayDays,
            hasEpfNumber: $hasEpfNumber,
            superOtMinutes: $superOtMinutes,
            superOtRate: $superOtRate,
        );

        $name = $employment->person?->name_with_initials ?? trim(($employment->person?->first_name ?? '').' '.($employment->person?->last_name ?? ''));

        $snapshot = [
            'employment_id' => $employment->id,
            'employee_no' => (string) $employment->employee_no,
            'name' => mb_substr($name, 0, 150),
            'employee_category_id' => $s->employee_category_id !== null ? (int) $s->employee_category_id : null,
            'org_unit_id' => $assignment?->org_unit_id,
            'designation_id' => $assignment?->designation_id,
            'employment_type' => $employment->type instanceof \BackedEnum ? $employment->type->value : (string) $employment->type,
            'epf_liable' => (bool) $employment->epf_liable,
            'epf_no' => $employment->epf_no,
            'basic_salary' => $basic,
            'ot_rate' => $otRate,
            'extra_day_method' => $extraDayMethod?->value,
            'attendance_tier_code' => $tierCode !== null && $tierCode !== '' ? (string) $tierCode : null,
            'expected_days' => $expected,
            'credited_days' => $credited,
            'extra_days' => $extra,
            'nopay_days' => $nopay,
            'late_minutes_chargeable' => $late,
            'ot_minutes' => $otMinutes,
            'carried_forward_in' => $cfIn,
            'is_cash' => (bool) ($bank?->is_cash ?? false),
            'super_ot_minutes' => $superOtMinutes,
            'super_ot_rate' => $superOtRate,
            'bank_id' => $bank?->bank_id,
            'bank_branch_id' => $bank?->bank_branch_id,
            'account_no' => $bank?->account_no,
            'account_name' => $bank?->account_name,
        ];

        return ['input' => $input, 'snapshot' => $snapshot];
    }

    private function otRate($comp, PayRules $rules): string
    {
        $mode = $comp->ot_rate_mode instanceof OtRateMode
            ? $comp->ot_rate_mode
            : OtRateMode::from((string) $comp->ot_rate_mode);

        if ($mode === OtRateMode::FIXED) {
            return $this->compensation->otRate($comp, $rules);
        }

        if ($rules->usePayGroup && $rules->otHoursDivisor > 0) {
            $product = bcmul((string) $comp->basic_salary, $rules->otMultiplier, 6);
            $raw = bcdiv($product, (string) $rules->otHoursDivisor, 6);

            return $this->money(round((float) $raw, 2, PHP_ROUND_HALF_UP));
        }

        return $this->compensation->otRate($comp, $rules);
    }

    /**
     * @param  array<string, ComponentSpec>  $components
     * @return array{0: string, 1: string}
     */
    private function packageTotals(Employment $employment, string $lookup, string $basic, array $components): array
    {
        $package = Money::toCents($basic);
        $fixed = Money::toCents($basic);

        foreach ($this->compensation->componentsOn($employment, $lookup) as $row) {
            $pc = $row->payComponent;
            if ($pc === null) {
                continue;
            }
            $cents = Money::toCents($this->money($row->amount));
            $spec = $components[(string) $pc->code] ?? null;
            $inPackage = $spec?->inSalaryPackage ?? (bool) $pc->in_salary_package;
            $isFixed = $spec?->isFixedAllowance ?? (bool) $pc->is_fixed_allowance;
            if ($inPackage) {
                $package += $cents;
            }
            if ($isFixed) {
                $fixed += $cents;
            }
        }

        return [Money::fromCents($package), Money::fromCents($fixed)];
    }

    private function mercantileHolidayDaysWorked(Employment $employment, PayPeriod $period): string
    {
        $dates = Holiday::query()
            ->where('company_id', $employment->company_id)
            ->where('kind', HolidayKind::MERCANTILE)
            ->whereDate('date', '>=', $period->start_date)
            ->whereDate('date', '<=', $period->end_date)
            ->pluck('date')
            ->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())
            ->all();

        if ($dates === []) {
            return '0.00';
        }

        $days = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereIn('work_date', $dates)
            ->whereNull('exception')
            ->whereIn('day_type', [DayType::FULL->value, DayType::HALF->value])
            ->count();

        return number_format($days, 2, '.', '');
    }

    private function lookupDate(Employment $e, string $periodEnd): string
    {
        if ($e->exit_date === null) {
            return $periodEnd;
        }

        $exit = CarbonImmutable::parse($e->exit_date)->toDateString();

        return $exit < $periodEnd ? $exit : $periodEnd;
    }

    /** @return list<PayItem> */
    private function buildItems(Employment $employment, $period, string $lookup): array
    {
        $items = [];
        $entries = $this->payEntries->for((int) $employment->id, $period);

        foreach ($this->compensation->componentsOn($employment, $lookup) as $row) {
            $pc = $row->payComponent;
            if ($pc === null) {
                continue;
            }
            $method = $pc->method instanceof CalcMethod ? $pc->method : CalcMethod::from((string) $pc->method);
            $code = (string) $pc->code;
            $amount = $this->money($row->amount);

            if ($method === CalcMethod::FIXED || $method === CalcMethod::PROPORTIONAL) {
                $items[] = new PayItem($code, $amount, null, 'employee_component', (int) $row->id);
            } elseif ($method === CalcMethod::QUANTITY_RATE || $method === CalcMethod::NIGHT_UNITS) {
                $qty = $entries
                    ->where('pay_component_id', $pc->id)
                    ->sum(fn ($e) => (float) ($e->quantity ?? 0));
                if ($qty > 0) {
                    $items[] = new PayItem($code, $amount, number_format($qty, 2, '.', ''), 'employee_component', (int) $row->id);
                }
            }
        }

        $presentCodes = array_map(fn (PayItem $item) => $item->code, $items);
        if (! in_array('HOSTEL', $presentCodes, true) && (bool) ($employment->hostel_available ?? false)) {
            $rate = $this->payRates->currentFor((int) $employment->company_id, 'HOSTEL', $lookup);
            if ($rate !== null) {
                $items[] = new PayItem('HOSTEL', $this->money($rate->amount), null, 'pay_rate', (int) $rate->id);
                $presentCodes[] = 'HOSTEL';
            }
        }

        $mealFlagsOn = $this->payRates->anyMealFlagOn(
            (bool) ($employment->food_breakfast ?? false),
            (bool) ($employment->food_lunch ?? false),
            (bool) ($employment->food_dinner ?? false),
        );
        if ($mealFlagsOn && ! in_array('MEALS', $presentCodes, true)) {
            $mealsTotal = $this->payRates->mealsTotalForFlags(
                (int) $employment->company_id,
                (bool) $employment->food_breakfast,
                (bool) $employment->food_lunch,
                (bool) $employment->food_dinner,
                $lookup,
            );
            if (bccomp($mealsTotal, '0.00', 2) > 0) {
                $items[] = new PayItem('MEALS', $mealsTotal, null, 'pay_rate', null);
                $presentCodes[] = 'MEALS';
            }
        }

        foreach ($entries as $entry) {
            $pc = $entry->payComponent;
            if ($pc === null) {
                $entry->load('payComponent');
                $pc = $entry->payComponent;
            }
            if ($pc === null) {
                continue;
            }
            $method = $pc->method instanceof CalcMethod ? $pc->method : CalcMethod::from((string) $pc->method);
            if ($method !== CalcMethod::ENTRY) {
                continue;
            }
            if ($mealFlagsOn && (string) $pc->code === 'MEALS') {
                continue;
            }
            $items[] = new PayItem(
                (string) $pc->code,
                $this->money($entry->amount),
                null,
                'pay_entry',
                (int) $entry->id,
            );
        }

        return $items;
    }

    /** @return array<string, string> */
    private function activeOverrides(PayRun $run, int $employmentId): array
    {
        $rows = PayRunOverride::query()
            ->with('payComponent')
            ->where('pay_run_id', $run->id)
            ->where('employment_id', $employmentId)
            ->where('status', OverrideStatus::APPROVED)
            ->whereNull('cancelled_at')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $code = $row->payComponent?->code;
            if ($code !== null) {
                $out[(string) $code] = $this->money($row->amount);
            }
        }

        return $out;
    }

    /** @return list<PayItem> */
    private function advanceItems(
        int $employmentId,
        $period,
        ?int $excludeAdvanceGroupId = null,
        bool $includeApprovedAdvances = false,
    ): array {
        $advances = $includeApprovedAdvances
            ? $this->advances->forProvisionalDeduction($employmentId, $period)
            : $this->advances->dueFor($employmentId, $period);

        $items = [];
        foreach ($advances as $a) {
            if ($excludeAdvanceGroupId !== null && (int) $a->advance_group_id === $excludeAdvanceGroupId) {
                continue;
            }
            $items[] = new PayItem(
                'ADVANCE',
                $this->money($a->approved_amount ?? $a->amount),
                null,
                'salary_advance',
                (int) $a->id,
            );
        }

        return $items;
    }

    /** @return list<PayItem> */
    private function loanItems(int $employmentId, $period): array
    {
        $items = [];
        foreach ($this->loans->dueFor($employmentId, $period) as $i) {
            $items[] = new PayItem('LOAN', $this->money($i->amount), null, 'loan_instalment', (int) $i->id);
        }

        return $items;
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function qty(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
