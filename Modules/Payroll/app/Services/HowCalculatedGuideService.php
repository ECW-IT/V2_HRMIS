<?php

namespace Modules\Payroll\Services;

use Carbon\CarbonImmutable;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Payroll\Enums\ExtraDayMethod;
use Modules\Payroll\Models\CategoryPayRule;
use Modules\Payroll\Models\CompanyPaySetting;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Models\PayGroupSetting;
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
     * @param  array{
     *   basic?: string,
     *   working_days?: string,
     *   expected_days?: string,
     *   ot_hours?: string,
     *   late_minutes?: int|string,
     *   extra_days?: string
     * }  $examples
     * @return array{
     *   as_of: string,
     *   common: list<array{label: string, example: string}>,
     *   categories: list<array{code: string, name: string, method: string, lines: list<array{label: string, example: string}>}>,
     *   missing: list<string>
     * }
     */
    public function build(Company $company, ?string $asOf = null, array $examples = []): array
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

        $basic = $this->exampleString($examples, 'basic', self::EXAMPLE_BASIC);
        $credited = $this->exampleString($examples, 'working_days', self::EXAMPLE_CREDITED);
        $expected = $this->exampleString($examples, 'expected_days', self::EXAMPLE_EXPECTED);
        $otHours = $this->exampleString($examples, 'ot_hours', self::EXAMPLE_OT_HOURS);
        $extraDays = $this->exampleString($examples, 'extra_days', self::EXAMPLE_EXTRA_DAYS);
        $lateMinutes = max(0, (int) ($examples['late_minutes'] ?? self::EXAMPLE_LATE_MINUTES));

        $epfBase = Money::fromCents(Money::ratio(
            Money::toCents($this->money($basic)),
            Money::toHundredths($this->money($credited)),
            max(1, Money::toHundredths($this->days1($expected))),
        ));

        $common = [];
        $common[] = $this->line(
            'basic salary × working days ÷ expected days = net basic salary',
            $this->money($basic).' × '.$this->money($credited).' ÷ '.$this->days1($expected).' = '.$this->money($epfBase),
        );

        if ($epfEe !== null) {
            $amount = $this->percentOf($epfBase, $epfEe);
            $common[] = $this->line(
                'EPF employee % × EPF base = EPF employee',
                $this->money($epfEe).'% × '.$this->money($epfBase).' = '.$this->money($amount),
            );
        }
        if ($epfEr !== null) {
            $amount = $this->percentOf($epfBase, $epfEr);
            $common[] = $this->line(
                'EPF employer % × EPF base = EPF employer',
                $this->money($epfEr).'% × '.$this->money($epfBase).' = '.$this->money($amount),
            );
        }
        if ($etf !== null) {
            $amount = $this->percentOf($epfBase, $etf);
            $common[] = $this->line(
                'ETF % × EPF base = ETF',
                $this->money($etf).'% × '.$this->money($epfBase).' = '.$this->money($amount),
            );
        }

        if ($settings !== null) {
            $otRate = Money::fromCents(Money::ratio(
                Money::toCents($this->money($basic)) * Money::toCents((string) $settings->ot_multiplier),
                1,
                (int) $settings->hours_per_month * 100,
            ));
            $otAmount = Money::fromCents(Money::ratio(
                Money::toCents($otRate),
                Money::toHundredths($this->money($otHours)),
                100,
            ));
            $common[] = $this->line(
                'basic salary × OT multiplier ÷ hours per month = OT rate',
                $this->money($basic).' × '.$this->money((string) $settings->ot_multiplier)
                    .' ÷ '.(string) $settings->hours_per_month.' = '.$this->money($otRate),
            );
            $common[] = $this->line(
                'OT rate × OT hours = OT amount',
                $this->money($otRate).' × '.$this->money($otHours).' = '.$this->money($otAmount),
            );

            $lateDivisor = max(1, (int) $settings->late_divisor);
            $lateAmount = Money::fromCents(Money::ratio(
                Money::toCents($this->money($basic)),
                $lateMinutes,
                $lateDivisor,
            ));
            $common[] = $this->line(
                'late minutes × basic salary ÷ late divisor = late deduction',
                $lateMinutes.' × '.$this->money($basic).' ÷ '.$lateDivisor.' = '.$this->money($lateAmount),
            );
        }

        foreach (PayGroup::query()->orderBy('name')->get() as $group) {
            $setting = PayGroupSetting::query()->where('pay_group_id', $group->id)->effectiveOn($day)->first();
            if ($setting === null) {
                continue;
            }
            $absent = '1.00';
            $package = $this->money($basic);
            $absence = Money::fromCents(Money::ratio(
                Money::toCents($package),
                Money::toHundredths($absent),
                max(1, (int) $setting->absence_divisor) * 100,
            ));
            $common[] = $this->line(
                $group->name.': salary package ÷ absence divisor × absent days = absence deduction',
                $package.' ÷ '.(int) $setting->absence_divisor.' × '.$absent.' = '.$this->money($absence),
            );
            $extra = Money::fromCents(Money::ratio(
                Money::toCents($this->money($basic)) * Money::toHundredths($this->money($extraDays)) * Money::toCents((string) $setting->extra_day_multiplier),
                1,
                max(1, (int) $setting->extra_day_divisor) * 100 * 100,
            ));
            $common[] = $this->line(
                $group->name.': basic ÷ extra day divisor × multiplier × extra days = extra day pay',
                $this->money($basic).' ÷ '.(int) $setting->extra_day_divisor.' × '.$this->money((string) $setting->extra_day_multiplier)
                    .' × '.$this->money($extraDays).' = '.$this->money($extra),
            );
            $otRate = Money::fromCents(Money::ratio(
                Money::toCents($this->money($basic)) * Money::toCents((string) $setting->ot_multiplier),
                1,
                max(1, (int) $setting->ot_hours_divisor) * 100,
            ));
            $common[] = $this->line(
                $group->name.': basic × OT multiplier ÷ OT hours divisor = OT rate',
                $this->money($basic).' × '.$this->money((string) $setting->ot_multiplier)
                    .' ÷ '.(int) $setting->ot_hours_divisor.' = '.$this->money($otRate),
            );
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
                    $extraDays,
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
                    'lines' => [
                        $this->line(
                            'extra day method',
                            'No extra-day method for this category.',
                        ),
                    ],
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

    /**
     * @return list<array{label: string, example: string}>
     */
    private function categoryLines(
        ExtraDayMethod $method,
        string $basic,
        string $expected,
        string $extra,
        ?CompanyPaySetting $settings,
    ): array {
        if ($settings === null) {
            return [
                $this->line(
                    'extra day pay',
                    'Set company pay settings to see the worked example.',
                ),
            ];
        }

        $mult = (string) $settings->ot_multiplier;
        $hoursMonth = (int) $settings->hours_per_month;
        $hoursDay = (int) $settings->hours_per_day;

        if ($method === ExtraDayMethod::HOURLY) {
            $amount = Money::fromCents(Money::ratio(
                Money::toCents($this->money($basic)) * $hoursDay * Money::toHundredths($this->money($extra)) * Money::toCents($mult),
                1,
                $hoursMonth * 100 * 100,
            ));

            return [
                $this->line(
                    'basic salary × OT multiplier × hours per day × extra days ÷ hours per month = extra day pay',
                    $this->money($basic).' × '.$this->money($mult).' × '.$hoursDay
                        .' × '.$this->money($extra).' ÷ '.$hoursMonth.' = '.$this->money($amount),
                ),
            ];
        }

        $amount = Money::fromCents(Money::ratio(
            Money::toCents($this->money($basic)) * Money::toHundredths($this->money($extra)) * Money::toCents($mult),
            1,
            max(1, Money::toHundredths($this->days1($expected))) * 100,
        ));

        return [
            $this->line(
                'basic salary × OT multiplier × extra days ÷ expected days = extra day pay',
                $this->money($basic).' × '.$this->money($mult).' × '.$this->money($extra)
                    .' ÷ '.$this->days1($expected).' = '.$this->money($amount),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $examples
     */
    private function exampleString(array $examples, string $key, string $fallback): string
    {
        $value = $examples[$key] ?? null;
        if (! is_string($value) || trim($value) === '' || ! is_numeric($value)) {
            return $fallback;
        }

        return $value;
    }

    /** @return array{label: string, example: string} */
    private function line(string $label, string $example): array
    {
        return [
            'label' => $label,
            'example' => $example,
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
