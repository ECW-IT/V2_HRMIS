<?php

namespace Modules\Payroll\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\Company;
use Modules\Payroll\Calculator\ComponentSpec;
use Modules\Payroll\Calculator\PayCalculator;
use Modules\Payroll\Calculator\PayResult;
use Modules\Payroll\Enums\AdvanceGroupStatus;
use Modules\Payroll\Enums\AdvanceStatus;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exceptions\InvalidAdvanceGroup;
use Modules\Payroll\Exceptions\PayCalculationError;
use Modules\Payroll\Imports\AdvanceGroupImport;
use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryAdvanceGroup;
use Modules\Payroll\Run\InputBuilder;

final class AdvanceGroupService
{
    public function __construct(
        private readonly InputBuilder $builder,
        private readonly PayCalculator $calculator,
        private readonly PayRuleService $payRules,
        private readonly PayComponentService $components,
    ) {}

    public function create(
        PayPeriod $period,
        string $scheduledDate,
        User $by,
        ?string $name = null,
        ?string $percentage = null,
        ?string $remarks = null,
    ): SalaryAdvanceGroup {
        $this->authorizeManage($by, (int) $period->company_id);
        $this->assertPeriodAcceptsAdvances($period);

        $scheduledDate = $this->dateString($scheduledDate);
        $this->assertValidDate($scheduledDate, 'A schedule date is required.');

        if (SalaryAdvanceGroup::query()
            ->where('company_id', $period->company_id)
            ->whereDate('scheduled_date', $scheduledDate)
            ->exists()) {
            throw new InvalidAdvanceGroup('A salary advance group is already created for this date.');
        }

        $defaultName = sprintf(
            '%04d-%02d advance %s',
            $period->year,
            $period->month,
            $scheduledDate,
        );
        $name = trim((string) ($name ?? '')) !== '' ? trim((string) $name) : $defaultName;
        if (mb_strlen($name) > 100) {
            throw new InvalidAdvanceGroup('Group name may be at most 100 characters.');
        }

        $percentage = $this->nullablePercentage($percentage);
        $code = $this->uniqueCode((int) $period->company_id, $period, $scheduledDate);

        return SalaryAdvanceGroup::query()->create([
            'company_id' => $period->company_id,
            'pay_period_id' => $period->id,
            'scheduled_date' => $scheduledDate,
            'name' => $name,
            'code' => $code,
            'percentage' => $percentage,
            'status' => AdvanceGroupStatus::OPEN,
            'remarks' => $remarks,
            'created_by' => $by->id,
        ]);
    }

    /**
     * @param  list<int>  $employmentIds
     * @return Collection<int, SalaryAdvance>
     */
    public function addEmployees(SalaryAdvanceGroup $group, array $employmentIds, User $by): Collection
    {
        $this->authorizeManage($by, (int) $group->company_id);
        $this->assertGroupOpen($group);
        $period = $group->payPeriod()->firstOrFail();
        $this->assertPeriodAcceptsAdvances($period);

        $ids = array_values(array_unique(array_map('intval', $employmentIds)));
        if ($ids === []) {
            throw new InvalidAdvanceGroup('Select at least one employee.');
        }

        return DB::transaction(function () use ($group, $ids, $by, $period) {
            $created = collect();

            foreach ($ids as $employmentId) {
                $employment = Employment::query()->findOrFail($employmentId);
                $this->assertEmploymentEligible($employment, $group, $period, $by);

                if (SalaryAdvance::query()
                    ->where('advance_group_id', $group->id)
                    ->where('employment_id', $employment->id)
                    ->exists()) {
                    throw new InvalidAdvanceGroup('Employee '.$employment->employee_no.' is already in this group.');
                }

                $fixture = $this->fixtureFor($group, $employment);
                $amount = $fixture['suggest'] ?? '0.00';

                $created->push($this->createLine($group, $employment, $period, $amount, $by));
            }

            return $created;
        });
    }

    /**
     * @return array{added: int, updated: int, errors: array<int, string>}
     */
    public function importExcel(SalaryAdvanceGroup $group, string $path, User $by): array
    {
        $this->authorizeManage($by, (int) $group->company_id);
        $this->assertGroupOpen($group);
        $period = $group->payPeriod()->firstOrFail();
        $this->assertPeriodAcceptsAdvances($period);

        $import = new AdvanceGroupImport;
        Excel::import($import, $path);

        if (count($import->rows) > 2000) {
            throw new InvalidAdvanceGroup('An advance group file may have at most 2000 rows.');
        }

        $errors = [];
        $toCreate = [];
        $toUpdate = [];

        foreach ($import->rows as $row) {
            $rowNumber = $row['row'];

            // Template lists every employee with a blank Amount; only filled amounts are imported.
            if ($row['amount'] === null || $row['amount'] === '') {
                continue;
            }

            try {
                if ($row['employee_no'] === '') {
                    throw new InvalidAdvanceGroup('Employee number is required.');
                }

                $employment = Employment::query()
                    ->where('company_id', $group->company_id)
                    ->where('employee_no', $row['employee_no'])
                    ->first();

                if ($employment === null) {
                    throw new InvalidAdvanceGroup('Unknown employee number.');
                }

                $this->assertEmploymentEligible($employment, $group, $period, $by);
                $amount = $this->money($row['amount']);
                if (bccomp($amount, '0.00', 2) <= 0) {
                    throw new InvalidAdvanceGroup('Advance amount must be greater than zero.');
                }

                $existing = SalaryAdvance::query()
                    ->where('advance_group_id', $group->id)
                    ->where('employment_id', $employment->id)
                    ->first();

                if ($existing !== null) {
                    if ($existing->status !== AdvanceStatus::PENDING) {
                        throw new InvalidAdvanceGroup('Only pending lines can be updated.');
                    }
                    $toUpdate[] = ['advance' => $existing, 'amount' => $amount];
                } else {
                    $toCreate[] = [
                        'employment' => $employment,
                        'amount' => $amount,
                    ];
                }
            } catch (InvalidAdvanceGroup $e) {
                $errors[$rowNumber] = $e->getMessage();
            }
        }

        if ($errors !== []) {
            return ['added' => 0, 'updated' => 0, 'errors' => $errors];
        }

        DB::transaction(function () use ($group, $period, $by, $toCreate, $toUpdate) {
            foreach ($toCreate as $row) {
                $this->createLine($group, $row['employment'], $period, $row['amount'], $by);
            }
            foreach ($toUpdate as $row) {
                $row['advance']->update(['amount' => $row['amount']]);
            }
        });

        return ['added' => count($toCreate), 'updated' => count($toUpdate), 'errors' => []];
    }

    public function updateAmount(SalaryAdvance $advance, string $amount, User $by): SalaryAdvance
    {
        $group = $advance->advanceGroup;
        if ($group === null) {
            throw new InvalidAdvanceGroup('This advance does not belong to a group.');
        }

        $this->authorizeManage($by, (int) $group->company_id);
        $this->assertGroupOpen($group);

        if ($advance->status !== AdvanceStatus::PENDING) {
            throw new InvalidAdvanceGroup('Only a pending advance can be edited.');
        }

        $amount = $this->money($amount);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidAdvanceGroup('Advance amount must be greater than zero.');
        }

        $advance->update(['amount' => $amount]);

        return $advance->fresh();
    }

    public function approve(SalaryAdvanceGroup $group, User $by): SalaryAdvanceGroup
    {
        $this->authorizeManage($by, (int) $group->company_id);

        if ($group->status !== AdvanceGroupStatus::OPEN) {
            throw new InvalidAdvanceGroup('Only an open group can be approved.');
        }

        $lines = $group->advances()->get();
        if ($lines->isEmpty()) {
            throw new InvalidAdvanceGroup('Add at least one employee before approving.');
        }

        foreach ($lines as $line) {
            if ($line->status !== AdvanceStatus::PENDING) {
                continue;
            }
            if (bccomp($this->money($line->amount), '0.00', 2) <= 0) {
                throw new InvalidAdvanceGroup('Every advance amount must be greater than zero before approving.');
            }
        }

        return DB::transaction(function () use ($group, $lines) {
            foreach ($lines as $line) {
                if ($line->status === AdvanceStatus::PENDING) {
                    $line->update(['status' => AdvanceStatus::APPROVED]);
                }
            }

            $group->update(['status' => AdvanceGroupStatus::APPROVED]);

            return $group->fresh();
        });
    }

    public function markPaid(SalaryAdvanceGroup $group, string $paidOn, ?string $reference, User $by): SalaryAdvanceGroup
    {
        $this->authorizePay($by, (int) $group->company_id);

        if ($group->status !== AdvanceGroupStatus::APPROVED) {
            throw new InvalidAdvanceGroup('Only an approved group can be marked paid.');
        }

        $paidOn = $this->dateString($paidOn);
        $this->assertValidDate($paidOn, 'A payment date is required.');
        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        if ($paidOn > $today) {
            throw new InvalidAdvanceGroup('Payment date cannot be in the future.');
        }

        return DB::transaction(function () use ($group, $paidOn, $reference, $by) {
            foreach ($group->advances()->where('status', AdvanceStatus::APPROVED)->get() as $advance) {
                $advance->update([
                    'status' => AdvanceStatus::PAID,
                    'paid_on' => $paidOn,
                    'paid_by' => $by->id,
                    'payment_reference' => $reference,
                ]);
            }

            $group->update(['status' => AdvanceGroupStatus::PAID]);

            return $group->fresh();
        });
    }

    public function cancel(SalaryAdvanceGroup $group, User $by): SalaryAdvanceGroup
    {
        $this->authorizeManage($by, (int) $group->company_id);

        if ($group->status !== AdvanceGroupStatus::OPEN) {
            throw new InvalidAdvanceGroup('Only an open group can be cancelled.');
        }

        return DB::transaction(function () use ($group) {
            $group->advances()
                ->whereIn('status', [AdvanceStatus::PENDING, AdvanceStatus::APPROVED])
                ->update(['status' => AdvanceStatus::CANCELLED]);

            $group->update(['status' => AdvanceGroupStatus::CANCELLED]);

            return $group->fresh();
        });
    }

    /**
     * @return array{last_month_gross: ?string, net_salary: ?string, now_earning: ?string, suggest: ?string}
     */
    public function fixtureFor(SalaryAdvanceGroup $group, Employment $employment): array
    {
        $period = $group->payPeriod()->firstOrFail();
        $prev = $this->previousMonth($period->year, $period->month);

        $prevPeriod = PayPeriod::query()
            ->where('company_id', $group->company_id)
            ->where('year', $prev['year'])
            ->where('month', $prev['month'])
            ->first();

        $row = null;
        if ($prevPeriod !== null) {
            $row = PayRunEmployee::query()
                ->where('employment_id', $employment->id)
                ->whereHas('payRun', function ($q) use ($prevPeriod): void {
                    $q->where('pay_period_id', $prevPeriod->id)
                        ->where('status', PayRunStatus::LOCKED);
                })
                ->orderByDesc('id')
                ->first();
        }

        $gross = null;
        $net = null;
        if ($row !== null) {
            $gross = bcadd($this->money($row->gross_sheet1), $this->money($row->gross_sheet2), 2);
            $net = $this->money($row->net_pay);
        }

        $suggest = null;
        if ($gross !== null && $group->percentage !== null) {
            $suggest = bcmul($gross, bcdiv($this->money($group->percentage), '100', 6), 2);
        }

        return [
            'last_month_gross' => $gross,
            'net_salary' => $net,
            'now_earning' => $this->nowEarning($group, $employment),
            'suggest' => $suggest,
        ];
    }

    /**
     * Attendance-based provisional net for the group's pay period
     * (earnings − deductions), excluding this group's own advances.
     */
    public function nowEarning(SalaryAdvanceGroup $group, Employment $employment): ?string
    {
        $result = $this->provisionalResult($group, $employment);

        return $result === null ? null : $this->money($result->netPay);
    }

    /**
     * Name/amount lines that make up now earning (provisional pay calc).
     *
     * @return array{
     *   net: string,
     *   gross: string,
     *   total_deductions: string,
     *   lines: list<array{code: string, name: string, kind: string, amount: string}>
     * }|null
     */
    public function nowEarningBreakdown(SalaryAdvanceGroup $group, Employment $employment): ?array
    {
        $result = $this->provisionalResult($group, $employment);
        if ($result === null) {
            return null;
        }

        $names = $this->components->catalogue()->mapWithKeys(
            fn ($c) => [(string) $c->code => (string) $c->name],
        );

        $lines = [];
        foreach ($result->lines as $line) {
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
        ];
    }

    private function provisionalResult(SalaryAdvanceGroup $group, Employment $employment): ?PayResult
    {
        $period = $group->payPeriod()->firstOrFail();

        $summary = PeriodTimeSummary::query()
            ->where('pay_period_id', $period->id)
            ->where('employment_id', $employment->id)
            ->orderByDesc('version')
            ->first();

        if ($summary === null) {
            return null;
        }

        try {
            $company = Company::query()->findOrFail($group->company_id);
            $rules = $this->payRules->rulesFor($company, $period->end_date->toDateString());
            $input = $this->builder->buildProvisional(
                $summary,
                $period,
                $rules,
                $this->componentSpecs(),
                (int) $group->id,
            );

            return $this->calculator->calculate($input);
        } catch (PayCalculationError) {
            return null;
        }
    }

    /**
     * @return list<array{
     *   advance: SalaryAdvance,
     *   employee_no: string,
     *   employee_name: string,
     *   amount: string,
     *   last_month_gross: ?string,
     *   net_salary: ?string,
     *   now_earning: ?string,
     *   suggest: ?string
     * }>
     */
    public function linesWithFixtures(SalaryAdvanceGroup $group): array
    {
        $group->loadMissing(['advances.employment.person']);
        $rows = [];

        foreach ($group->advances->sortBy(fn (SalaryAdvance $a) => $a->employment?->employee_no) as $advance) {
            $employment = $advance->employment;
            $fixture = $employment !== null
                ? $this->fixtureFor($group, $employment)
                : ['last_month_gross' => null, 'net_salary' => null, 'now_earning' => null, 'suggest' => null];

            $rows[] = [
                'advance' => $advance,
                'employee_no' => (string) ($employment?->employee_no ?? ''),
                'employee_name' => (string) ($employment?->person?->name_with_initials ?? ''),
                'amount' => $this->money($advance->amount),
                'last_month_gross' => $fixture['last_month_gross'],
                'net_salary' => $fixture['net_salary'],
                'now_earning' => $fixture['now_earning'],
                'suggest' => $fixture['suggest'],
            ];
        }

        return $rows;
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

    public function suggestedName(PayPeriod $period, string $scheduledDate): string
    {
        $scheduledDate = $this->dateString($scheduledDate);

        return sprintf('%04d-%02d advance %s', $period->year, $period->month, $scheduledDate);
    }

    private function createLine(
        SalaryAdvanceGroup $group,
        Employment $employment,
        PayPeriod $period,
        string $amount,
        User $by,
    ): SalaryAdvance {
        $amount = $this->money($amount);

        return SalaryAdvance::query()->create([
            'company_id' => $group->company_id,
            'employment_id' => $employment->id,
            'pay_period_id' => $period->id,
            'advance_group_id' => $group->id,
            'amount' => $amount,
            'requested_on' => now(config('app.timezone'))->toDateString(),
            'reason' => null,
            'voucher_no' => $group->name,
            'status' => AdvanceStatus::PENDING,
            'approval_request_id' => null,
            'created_by' => $by->id,
        ]);
    }

    private function assertEmploymentEligible(
        Employment $employment,
        SalaryAdvanceGroup $group,
        PayPeriod $period,
        User $by,
    ): void {
        if ((int) $employment->company_id !== (int) $group->company_id) {
            throw new InvalidAdvanceGroup('Employment must belong to the same company.');
        }

        $this->refuseSelf($by, $employment);

        $status = $employment->status instanceof EmploymentStatus
            ? $employment->status
            : EmploymentStatus::from((string) $employment->status);
        if ($status !== EmploymentStatus::ACTIVE) {
            throw new InvalidAdvanceGroup('The employee must be active.');
        }

        $start = $this->dateString($period->start_date);
        $end = $this->dateString($period->end_date);
        $hire = $this->dateString($employment->hire_date);
        $exit = $employment->exit_date !== null ? $this->dateString($employment->exit_date) : null;
        if ($hire > $end || ($exit !== null && $exit < $start)) {
            throw new InvalidAdvanceGroup('The employee was not employed in this period.');
        }
    }

    private function assertGroupOpen(SalaryAdvanceGroup $group): void
    {
        if ($group->status !== AdvanceGroupStatus::OPEN) {
            throw new InvalidAdvanceGroup('Only an open group can be changed.');
        }
    }

    private function assertPeriodAcceptsAdvances(PayPeriod $p): void
    {
        if (app(PayRunService::class)->isPeriodFrozen((int) $p->id)) {
            throw new InvalidAdvanceGroup('Advances are closed for this period.');
        }
    }

    private function uniqueCode(int $companyId, PayPeriod $period, string $scheduledDate): string
    {
        $base = sprintf(
            '%04d%02d-%s',
            $period->year,
            $period->month,
            str_replace('-', '', $scheduledDate),
        );

        $code = $base;
        $suffix = 2;
        while (SalaryAdvanceGroup::query()
            ->where('company_id', $companyId)
            ->where('code', $code)
            ->exists()) {
            $code = $base.'-'.$suffix;
            $suffix++;
        }

        return $code;
    }

    /** @return array{year: int, month: int} */
    private function previousMonth(int $year, int $month): array
    {
        if ($month === 1) {
            return ['year' => $year - 1, 'month' => 12];
        }

        return ['year' => $year, 'month' => $month - 1];
    }

    private function nullablePercentage(?string $percentage): ?string
    {
        if ($percentage === null || trim($percentage) === '') {
            return null;
        }

        $value = $this->money($percentage);
        if (bccomp($value, '0.00', 2) < 0 || bccomp($value, '100.00', 2) > 0) {
            throw new InvalidAdvanceGroup('Percentage must be between 0 and 100.');
        }

        return $value;
    }

    private function refuseSelf(User $by, Employment $e): void
    {
        if ($by->person_id !== null && (int) $by->person_id === (int) $e->person_id) {
            throw new AuthorizationException('You cannot request an advance for yourself.');
        }
    }

    private function authorizeManage(User $by, int $companyId): void
    {
        if (! $by->can('advance.manage') || ! $this->canAccessCompany($by, $companyId)) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }

    private function authorizePay(User $by, int $companyId): void
    {
        if (! $by->can('advance.pay') || ! $this->canAccessCompany($by, $companyId)) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }

    private function canAccessCompany(User $by, int $companyId): bool
    {
        if ($by->all_companies) {
            return true;
        }

        return $by->companies()->where('companies.id', $companyId)->exists();
    }

    private function assertValidDate(string $date, string $message): void
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, config('app.timezone'));
        } catch (\Throwable) {
            throw new InvalidAdvanceGroup($message);
        }

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidAdvanceGroup($message);
        }
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function dateString(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string) $value;
    }
}
