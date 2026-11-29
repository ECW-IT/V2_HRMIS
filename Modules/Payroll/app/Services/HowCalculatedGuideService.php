<?php

namespace Modules\Payroll\Services;

use Carbon\CarbonImmutable;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Payroll\Enums\ExtraDayMethod;
use Modules\Payroll\Models\CategoryPayRule;
use Modules\Payroll\Models\CompanyPaySetting;
use Modules\Payroll\Models\StatutoryRate;
use Modules\Payroll\Support\Money;

/** Builds shared (and category-specific) how-calculated example lines for display. */
final class HowCalculatedGuideService
{
    private const EXAMPLE_BASIC = '45000.00';

    private const EXAMPLE_CREDITED = '24.00';

    private const EXAMPLE_EXPECTED = '25.0';

    private const EXAMPLE_EXTRA_DAYS = '1.00';

    private const EXAMPLE_OT_HOURS = '10.00';

    private const EXAMPLE_LATE_MINUTES = 30;

    /**
     * @return array{
     *   as_of: string,
     *   common: list<string>,
     *   categories: list<array{code: string, name: string, method: string, lines: list<string>}>,
     *   missing: list<string>
     * }
     */
    public function build(Company $company, ?string $asOf = null): array
    {
        $day = $asOf !== null && $asOf !== ''
            ? CarbonImmutable::parse($asOf)->toDateString()
            : CarbonImmutable::now(config('app.timezone'))->toDateString();

        $missing = [];
        $epfEe = $this->statutoryPercent('EPF_EE', $day);
        $epfEr = $this->statutoryPercent('EPF_ER', $day);
        $etf = $this->statutoryPercent('ETF', $day);
        $settings = CompanyPaySetting::query()
            ->where('company_id', $company->id)
            ->effectiveOn($day)
            ->first();

        if ($epfEe === null) {
            $missing[] = 'No EPF employee rate.';
        }
        if ($epfEr === null) {
            $missing[] = 'No EPF employer rate.';
        }
        if ($etf === null) {
            $missing[] = 'No ETF rate.';
        }
        if ($settings === null) {
            $missing[] = 'No company pay settings.';
        }

        $basic = self::EXAMPLE_BASIC;
        $credited = self::EXAMPLE_CREDITED;
        $expected = self::EXAMPLE_EXPECTED;
        $epfBase = Money::fromCents(Money::ratio(
            Money::toCents($basic),
            Money::toHundredths($credited),
            Money::toHundredths($expected),
        ));

        $common = [];
        $common[] = $this->money($basic).' × '.$this->money($credited).' ÷ '.$this->days1($expected).' = '.$this->money($epfBase);

        if ($epfEe !== null) {
            $common[] = $this->money($this->percentOf($epfBase, $epfEe))
                .' on EPF base '.$this->money($epfBase)
                .' (EPF employee '.$this->money($epfEe).'%)';
        }
        if ($epfEr !== null) {
            $common[] = $this->money($this->percentOf($epfBase, $epfEr))
                .' on EPF base '.$this->money($epfBase)
                .' (EPF employer '.$this->money($epfEr).'%)';
        }
        if ($etf !== null) {
            $common[] = $this->money($this->percentOf($epfBase, $etf))
                .' on EPF base '.$this->money($epfBase)
                .' (ETF '.$this->money($etf).'%)';
        }

        if ($settings !== null) {
            $otRate = Money::fromCents(Money::ratio(
                Money::toCents($basic) * Money::toCents((string) $settings->ot_multiplier),
                1,
                (int) $settings->hours_per_month * 100,
            ));
            $otAmount = Money::fromCents(Money::ratio(
                Money::toCents($otRate),
                Money::toHundredths(self::EXAMPLE_OT_HOURS),
                100,
            ));
            $common[] = $this->money($basic).' × '.$this->money((string) $settings->ot_multiplier)
                .' ÷ '.(string) $settings->hours_per_month.' = '.$this->money($otRate).' OT rate';
            $common[] = $this->money($otRate).' × '.$this->money(self::EXAMPLE_OT_HOURS)
                .' hours = '.$this->money($otAmount);

            $lateDivisor = max(1, (int) $settings->late_divisor);
            $lateAmount = Money::fromCents(Money::ratio(
                Money::toCents($basic),
                self::EXAMPLE_LATE_MINUTES,
                $lateDivisor,
            ));
            $common[] = self::EXAMPLE_LATE_MINUTES.' chargeable late minutes on basic '.$this->money($basic)
                .' ÷ '.$lateDivisor.' = '.$this->money($lateAmount);
        }

        $categories = [];
        $rules = CategoryPayRule::query()
            ->with('employeeCategory')
            ->effectiveOn($day)
            ->orderBy('employee_category_id')
            ->get();

        foreach ($rules as $rule) {
            $category = $rule->employeeCategory;
            if ($category === null) {
                continue;
            }

            $categories[] = [
                'code' => (string) $category->code,
                'name' => (string) $category->name,
                'method' => $rule->extra_day_method instanceof ExtraDayMethod
                    ? $rule->extra_day_method->value
                    : (string) $rule->extra_day_method,
                'lines' => $this->categoryLines(
                    $rule->extra_day_method instanceof ExtraDayMethod
                        ? $rule->extra_day_method
                        : ExtraDayMethod::from((string) $rule->extra_day_method),
                    $basic,
                    $expected,
                    $settings,
                ),
            ];
        }

        if ($categories === []) {
            foreach (EmployeeCategory::query()->where('is_active', true)->orderBy('code')->get() as $category) {
                $categories[] = [
                    'code' => (string) $category->code,
                    'name' => (string) $category->name,
                    'method' => 'Not set',
                    'lines' => ['No extra-day method for this category.'],
                ];
            }
        }

        return [
            'as_of' => $day,
            'common' => $common,
            'categories' => $categories,
            'missing' => $missing,
        ];
    }

    /** @return list<string> */
    private function categoryLines(
        ExtraDayMethod $method,
        string $basic,
        string $expected,
        ?CompanyPaySetting $settings,
    ): array {
        $extra = self::EXAMPLE_EXTRA_DAYS;

        if ($settings === null) {
            return ['Set company pay settings to see the worked example.'];
        }

        $mult = (string) $settings->ot_multiplier;
        $hoursMonth = (int) $settings->hours_per_month;
        $hoursDay = (int) $settings->hours_per_day;

        if ($method === ExtraDayMethod::HOURLY) {
            $amount = Money::fromCents(Money::ratio(
                Money::toCents($basic) * $hoursDay * Money::toHundredths($extra) * Money::toCents($mult),
                1,
                $hoursMonth * 100 * 100,
            ));

            return [
                $this->money($basic).' × '.$this->money($mult).' × '.$hoursDay
                    .' × '.$this->money($extra).' ÷ '.$hoursMonth.' = '.$this->money($amount)
                    .' (hourly extra day)',
            ];
        }

        $amount = Money::fromCents(Money::ratio(
            Money::toCents($basic) * Money::toHundredths($extra) * Money::toCents($mult),
            1,
            Money::toHundredths($expected) * 100,
        ));

        return [
            $this->money($basic).' × '.$this->money($mult).' × '.$this->money($extra)
                .' ÷ '.$this->days1($expected).' = '.$this->money($amount)
                .' (daily extra day)',
        ];
    }

    private function statutoryPercent(string $code, string $day): ?string
    {
        $row = StatutoryRate::query()
            ->where('code', $code)
            ->whereDate('effective_from', '<=', $day)
            ->where(function ($q) use ($day) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day);
            })
            ->orderByDesc('effective_from')
            ->first();

        return $row !== null ? $this->money((string) $row->percent) : null;
    }

    private function percentOf(string $base, string $percent): string
    {
        return Money::fromCents(Money::ratio(
            Money::toCents($base) * Money::toCents($percent),
            1,
            100 * 100,
        ));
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
