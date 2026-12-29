<?php

namespace Modules\Attendance\Services;

use Carbon\Carbon;
use Modules\Attendance\Exceptions\InvalidSuperOtAllowance;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Attendance\Models\SuperOtAllowance;
use Modules\Calendar\Enums\PeriodStatus;
use Modules\Calendar\Models\PayPeriod;
use Modules\Organisation\Models\Company;

final class SuperOtAllowanceService
{
    /** @var array<int, SuperOtAllowance|null> */
    private array $companyCache = [];

    public function forCompany(Company $company): ?SuperOtAllowance
    {
        if (array_key_exists((int) $company->id, $this->companyCache)) {
            return $this->companyCache[(int) $company->id];
        }

        return $this->companyCache[(int) $company->id] = SuperOtAllowance::query()
            ->where('company_id', $company->id)
            ->first();
    }

    public function save(Company $company, ?string $from, ?string $to, bool $active): SuperOtAllowance
    {
        $from = $this->date($from);
        $to = $this->date($to);

        if ($active && $from === null) {
            throw new InvalidSuperOtAllowance('Effective from is required when Super OT is active.');
        }

        if ($from !== null && $to !== null && $to < $from) {
            throw new InvalidSuperOtAllowance('Effective to cannot be before effective from.');
        }

        $existing = $this->forCompany($company);
        $oldFrom = $existing?->effective_from?->toDateString();
        $oldTo = $existing?->effective_to?->toDateString();

        $row = SuperOtAllowance::query()->updateOrCreate(
            ['company_id' => $company->id],
            [
                'effective_from' => $from,
                'effective_to' => $to,
                'is_active' => $active,
            ],
        );

        $this->companyCache[(int) $company->id] = $row;
        $this->recompute($company, $oldFrom, $oldTo, $from, $to);

        return $row->fresh();
    }

    public function covers(Company|int $company, \DateTimeInterface|string $workDate): bool
    {
        $companyId = $company instanceof Company ? (int) $company->id : $company;
        $day = Carbon::parse($workDate, config('app.timezone'))->toDateString();

        if (! array_key_exists($companyId, $this->companyCache)) {
            $this->companyCache[$companyId] = SuperOtAllowance::query()
                ->where('company_id', $companyId)
                ->first();
        }
        $row = $this->companyCache[$companyId];

        if ($row === null || ! $row->is_active || $row->effective_from === null) {
            return false;
        }

        $from = $row->effective_from->toDateString();
        if ($day < $from) {
            return false;
        }

        if ($row->effective_to !== null && $day > $row->effective_to->toDateString()) {
            return false;
        }

        return true;
    }

    private function recompute(Company $company, ?string $oldFrom, ?string $oldTo, ?string $newFrom, ?string $newTo): void
    {
        $starts = array_values(array_filter([$oldFrom, $newFrom]));
        if ($starts === []) {
            return;
        }

        $today = Carbon::now(config('app.timezone'))->toDateString();
        $from = min($starts);
        $ends = [];
        if ($oldFrom !== null) {
            $ends[] = $oldTo ?? $today;
        }
        if ($newFrom !== null) {
            $ends[] = $newTo ?? $today;
        }
        $to = max($ends);

        if ($from > $today) {
            return;
        }

        if ($to > $today) {
            $to = $today;
        }

        app(TimecardService::class)->computeRange((int) $company->id, $from, $to);
        $this->refreshSummaries($company, $from, $to);
    }

    private function refreshSummaries(Company $company, string $from, string $to): void
    {
        $periods = PayPeriod::query()
            ->where('company_id', $company->id)
            ->whereDate('end_date', '>=', $from)
            ->whereDate('start_date', '<=', $to)
            ->get();

        $close = app(PeriodCloseService::class);

        foreach ($periods as $period) {
            $hasStored = PeriodTimeSummary::query()
                ->where('pay_period_id', $period->id)
                ->exists();

            if ($hasStored && $period->status === PeriodStatus::OPEN) {
                $close->snapshotSummaries($period);
            }
        }
    }

    private function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        return Carbon::parse($value, config('app.timezone'))->toDateString();
    }
}
