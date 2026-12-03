<?php

namespace Modules\Payroll\Services;

use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Attendance\Services\SummaryService;
use Modules\Attendance\Summaries\SummaryCalculator;
use Modules\Attendance\Summaries\SummaryFigures;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\Company;
use Modules\Payroll\Calculator\ComponentSpec;
use Modules\Payroll\Calculator\PayCalculator;
use Modules\Payroll\Calculator\PayResult;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Exceptions\PayCalculationError;
use Modules\Payroll\Run\InputBuilder;

final class ProvisionalEarningsService
{
    public function __construct(
        private readonly InputBuilder $builder,
        private readonly PayCalculator $calculator,
        private readonly PayRuleService $payRules,
        private readonly PayComponentService $components,
        private readonly SummaryCalculator $summaries,
        private readonly SummaryService $summaryService,
    ) {}

    /**
     * Attendance-based provisional net for a pay period (earnings − deductions).
     * Uses a stored PeriodTimeSummary when present; otherwise live attendance.
     */
    public function nowEarning(
        Employment $employment,
        PayPeriod $period,
        ?int $excludeAdvanceGroupId = null,
    ): ?string {
        $bundle = $this->provisionalBundle($employment, $period, $excludeAdvanceGroupId);

        return $bundle === null ? null : $this->money($bundle['result']->netPay);
    }

    /**
     * @return array{
     *   net: string,
     *   gross: string,
     *   total_deductions: string,
     *   lines: list<array{code: string, name: string, kind: string, amount: string}>,
     *   attendance: list<array{label: string, value: string}>
     * }|null
     */
    public function nowEarningBreakdown(
        Employment $employment,
        PayPeriod $period,
        ?int $excludeAdvanceGroupId = null,
    ): ?array {
        $bundle = $this->provisionalBundle($employment, $period, $excludeAdvanceGroupId);
        if ($bundle === null) {
            return null;
        }

        $result = $bundle['result'];
        $names = $this->components->catalogue()->mapWithKeys(
            fn ($c) => [(string) $c->code => (string) $c->name],
        );

        $lines = [];
        foreach ($result->lines as $line) {
            if ($line->kind === ComponentKind::EMPLOYER) {
                continue;
            }
            $lines[] = [
                'code' => $line->code,
                'name' => (string) ($names[$line->code] ?? $line->code),
                'kind' => $line->kind->value,
                'amount' => $this->money($line->amount),
            ];
        }

        return [
            'net' => $this->money($result->netPay),
            'gross' => $this->money($result->gross),
            'total_deductions' => $this->money($result->totalDeductions),
            'lines' => $lines,
            'attendance' => $this->attendanceDetails($bundle['summary']),
        ];
    }

    /**
     * @return list<array{
     *   employment_id: int,
     *   employee_no: string,
     *   employee_name: string,
     *   now_earning: ?string
     * }>
     */
    public function rowsForPeriod(PayPeriod $period): array
    {
        $employments = $this->summaryService->employmentsIn($period)->loadMissing('person');

        $rows = [];
        foreach ($employments as $employment) {
            /** @var Employment $employment */
            $person = $employment->person;
            $name = $person?->name_with_initials
                ?? trim(($person?->first_name ?? '').' '.($person?->last_name ?? ''));

            $rows[] = [
                'employment_id' => (int) $employment->id,
                'employee_no' => (string) $employment->employee_no,
                'employee_name' => $name !== '' ? $name : '—',
                'now_earning' => $this->nowEarning($employment, $period),
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp($a['employee_no'], $b['employee_no']));

        return $rows;
    }

    /**
     * @return array{result: PayResult, summary: PeriodTimeSummary}|null
     */
    private function provisionalBundle(
        Employment $employment,
        PayPeriod $period,
        ?int $excludeAdvanceGroupId,
    ): ?array {
        $summary = PeriodTimeSummary::query()
            ->where('pay_period_id', $period->id)
            ->where('employment_id', $employment->id)
            ->orderByDesc('version')
            ->first();

        if ($summary === null) {
            $summary = $this->unsavedSummaryFromLive($employment, $period);
        }

        try {
            $company = Company::query()->findOrFail($period->company_id);
            $rules = $this->payRules->rulesFor($company, $period->end_date->toDateString());
            $input = $this->builder->buildProvisional(
                $summary,
                $period,
                $rules,
                $this->componentSpecs(),
                $excludeAdvanceGroupId,
            );

            return [
                'result' => $this->calculator->calculate($input),
                'summary' => $summary,
            ];
        } catch (PayCalculationError) {
            return null;
        }
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function attendanceDetails(PeriodTimeSummary $summary): array
    {
        return [
            ['label' => 'Worked days', 'value' => $this->qty($summary->worked_days)],
        ];
    }

    private function qty(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function unsavedSummaryFromLive(Employment $employment, PayPeriod $period): PeriodTimeSummary
    {
        $figures = $this->summaries->for($employment, $period);

        return $this->periodTimeSummaryFromFigures($employment, $period, $figures);
    }

    private function periodTimeSummaryFromFigures(
        Employment $employment,
        PayPeriod $period,
        SummaryFigures $figures,
    ): PeriodTimeSummary {
        return new PeriodTimeSummary([
            'company_id' => $employment->company_id,
            'pay_period_id' => $period->id,
            'employment_id' => $employment->id,
            'version' => 0,
            'employee_category_id' => $figures->categoryId,
            'attendance_mode' => $figures->attendanceMode,
            'employed_days' => $figures->employedDays,
            'expected_days' => $figures->expectedDays,
            'worked_days' => $figures->workedDays,
            'full_days' => $figures->fullDays,
            'half_days' => $figures->halfDays,
            'short_days' => $figures->shortDays,
            'short_leave_count' => $figures->shortLeaveCount,
            'paid_leave_days' => $figures->paidLeaveDays,
            'unpaid_leave_days' => $figures->unpaidLeaveDays,
            'credited_days' => $figures->creditedDays,
            'extra_days' => $figures->extraDays,
            'nopay_days' => $figures->nopayDays,
            'late_minutes_total' => $figures->lateMinutesTotal,
            'late_minutes_chargeable' => $figures->lateMinutesChargeable,
            'ot_normal_minutes' => $figures->otNormalMinutes,
            'ot_double_minutes' => $figures->otDoubleMinutes,
            'has_override' => $figures->hasOverride,
        ]);
    }

    /** @return array<string, ComponentSpec> */
    private function componentSpecs(): array
    {
        $out = [];
        foreach ($this->components->catalogue() as $c) {
            $out[$c->code] = new ComponentSpec(
                $c->code,
                $c->kind,
                $c->method,
                (int) $c->sheet,
                (bool) $c->epf_liable,
                (bool) $c->taxable,
                (int) $c->display_order,
                $c->night_base_hours !== null ? (int) $c->night_base_hours : null,
            );
        }

        return $out;
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
