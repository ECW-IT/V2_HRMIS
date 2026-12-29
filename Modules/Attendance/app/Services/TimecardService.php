<?php

namespace Modules\Attendance\Services;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Attendance\Contracts\DayPayRulesProvider;
use Modules\Attendance\Contracts\LeaveDayProvider;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\AttendanceMode;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\DecisionLogKind;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Enums\TimecardException;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\EmploymentTimeProfile;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Models\TimecardDecisionLog;
use Modules\Attendance\Timecards\DayCalculator;
use Modules\Calendar\Services\HolidayService;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\Company;

final class TimecardService
{
    public function __construct(
        private readonly DayCalculator $calculator,
        private readonly TimeProfileService $profiles,
        private readonly PayPeriodService $periods,
        private readonly HolidayService $holidays,
        private readonly DayPayRulesProvider $dayPayRules,
        private readonly SuperOtAllowanceService $superOtAllowances,
        private readonly LeaveDayProvider $leaveDays,
    ) {}

    /**
     * @var array{
     *     day: string,
     *     punches: array<int, list<Punch>>,
     *     adjustments: array<int, Collection<int, AttendanceAdjustment>>,
     *     profiles: array<int, EmploymentTimeProfile|null>,
     *     cards: array<int, Timecard|null>,
     *     companies: array<int, Company>
     * }|null
     */
    private ?array $prime = null;

    /** @var array<int, Company> */
    private array $companies = [];

    /**
     * Load punches, adjustments, profiles, and cards for one work date.
     *
     * @param  list<int>  $employmentIds
     */
    public function primeDay(string $workDate, array $employmentIds): void
    {
        $day = Carbon::parse($workDate, config('app.timezone'))->toDateString();
        $ids = array_values(array_unique(array_map('intval', $employmentIds)));
        $this->prime = [
            'day' => $day,
            'punches' => [],
            'adjustments' => [],
            'profiles' => [],
            'cards' => [],
            'companies' => [],
        ];

        $this->leaveDays->primeDay($ids, $day);

        if ($ids === []) {
            return;
        }

        $punches = Punch::query()
            ->whereIn('employment_id', $ids)
            ->where('resolution', PunchResolution::RESOLVED)
            ->forWorkDay($day)
            ->orderBy('punched_at')
            ->get()
            ->groupBy(fn (Punch $punch) => (int) $punch->employment_id);

        $adjustments = AttendanceAdjustment::withoutGlobalScopes()
            ->whereIn('employment_id', $ids)
            ->where('work_date', $day)
            ->where('status', AdjustmentStatus::APPROVED)
            ->orderBy('id')
            ->get()
            ->groupBy(fn (AttendanceAdjustment $row) => (int) $row->employment_id);

        $profiles = EmploymentTimeProfile::query()
            ->with(['shift.breaks', 'breaks'])
            ->whereIn('employment_id', $ids)
            ->effectiveOn($day)
            ->get()
            ->keyBy(fn (EmploymentTimeProfile $profile) => (int) $profile->employment_id);

        $cards = Timecard::withoutGlobalScopes()
            ->whereIn('employment_id', $ids)
            ->where('work_date', $day)
            ->get()
            ->keyBy(fn (Timecard $card) => (int) $card->employment_id);

        $employments = Employment::query()
            ->with('employeeCategory.breaks')
            ->whereIn('id', $ids)
            ->get(['id', 'company_id', 'employee_category_id']);

        $companyIds = $employments->pluck('company_id')->unique()->filter()->all();
        $companies = Company::query()->whereIn('id', $companyIds)->get()->keyBy('id');

        foreach ($ids as $id) {
            $this->prime['punches'][$id] = array_values(($punches->get($id) ?? collect())->all());
            $this->prime['adjustments'][$id] = $adjustments->get($id) ?? collect();
            $this->prime['profiles'][$id] = $profiles->get($id);
            $this->prime['cards'][$id] = $cards->get($id);
        }

        foreach ($companies as $company) {
            $this->companies[(int) $company->id] = $company;
            $this->prime['companies'][(int) $company->id] = $company;
        }

        foreach ($employments as $employment) {
            $this->prime['employments'][(int) $employment->id] = $employment;
        }
    }

    public function clearPrime(): void
    {
        $this->prime = null;
    }

    /** @return list<CarbonImmutable> */
    public function effectivePunches(int $employmentId, string $workDate): array
    {
        $adjustments = $this->primedAdjustments($employmentId, $workDate)
            ?? app(AdjustmentService::class)->approvedFor($employmentId, $workDate);
        $voidedPunchIds = $adjustments
            ->filter(fn ($a) => in_array($a->type, [AdjustmentType::VOID_PUNCH, AdjustmentType::CHANGE_PUNCH], true))
            ->pluck('punch_id')
            ->filter()
            ->all();

        $punchRows = $this->primedPunches($employmentId, $workDate) ?? Punch::query()
            ->where('employment_id', $employmentId)
            ->where('resolution', PunchResolution::RESOLVED)
            ->forWorkDay($workDate)
            ->orderBy('punched_at')
            ->get();
        $times = $punchRows
            ->when($voidedPunchIds !== [], fn ($rows) => $rows->whereNotIn('id', $voidedPunchIds))
            ->map(fn (Punch $p) => CarbonImmutable::parse($p->punched_at, config('app.timezone')))
            ->all();

        foreach ($adjustments->whereIn('type', [AdjustmentType::ADD_PUNCH, AdjustmentType::CHANGE_PUNCH]) as $add) {
            if ($add->punched_at !== null) {
                $times[] = CarbonImmutable::parse($add->punched_at, config('app.timezone'));
            }
        }

        usort($times, fn (CarbonImmutable $a, CarbonImmutable $b) => $a <=> $b);

        return array_values($times);
    }

    public function isLocked(int $companyId, \DateTimeInterface|string $workDate): bool
    {
        return false;
    }

    public function compute(Employment|int $employment, \DateTimeInterface|string $workDate): ?Timecard
    {
        $employment = $employment instanceof Employment
            ? $employment
            : Employment::query()->findOrFail($employment);

        $day = Carbon::parse($workDate, config('app.timezone'))->toDateString();
        $company = $this->company((int) $employment->company_id);
        $period = $this->periods->ensure($company, (int) Carbon::parse($day)->year, (int) Carbon::parse($day)->month);
        $this->attachPrimedCategory($employment);

        $today = Carbon::now(config('app.timezone'))->toDateString();
        $hire = Carbon::parse($employment->hire_date)->toDateString();
        $exit = $employment->exit_date !== null
            ? Carbon::parse($employment->exit_date)->toDateString()
            : null;

        if ($day < $hire || ($exit !== null && $day > $exit) || $day > $today) {
            $this->deleteUnlockedRow((int) $employment->id, $day);

            return null;
        }

        $punches = $this->effectivePunches((int) $employment->id, $day);
        $profile = $this->primeHas((int) $employment->id, $day)
            ? ($this->prime['profiles'][(int) $employment->id] ?? null)
            : $this->profiles->on($employment, $day);
        $profile?->loadMissing(['shift.breaks']);

        if ($profile === null && $punches === []) {
            $this->deleteUnlockedRow((int) $employment->id, $day);

            return null;
        }

        if ($profile !== null && $profile->attendance_mode === AttendanceMode::NO_PUNCH) {
            $this->deleteUnlockedRow((int) $employment->id, $day);

            return null;
        }

        $isHoliday = $this->holidays->on((int) $employment->company_id, $day) !== null;
        $existing = $this->primeHas((int) $employment->id, $day)
            ? ($this->prime['cards'][(int) $employment->id] ?? null)
            : Timecard::withoutGlobalScopes()
                ->where('employment_id', $employment->id)
                ->where('work_date', $day)
                ->first();

        if ($profile === null) {
            $first = $punches[0] ?? null;
            $last = count($punches) > 1 ? $punches[count($punches) - 1] : null;
            $engine = [
                'company_id' => $employment->company_id,
                'employment_id' => $employment->id,
                'work_date' => $day,
                'pay_period_id' => $period->id,
                'shift_id' => null,
                'first_in' => $first?->format('Y-m-d H:i:s'),
                'last_out' => $last?->format('Y-m-d H:i:s'),
                'punch_count' => count($punches),
                'day_type' => DayType::NONE,
                'day_value' => 0,
                'short_leave' => false,
                'late_in_minutes' => 0,
                'early_out_minutes' => 0,
                'ot_morning_minutes' => 0,
                'ot_evening_minutes' => 0,
                'super_ot_minutes' => 0,
                'super_ot_status' => null,
                'super_ot_from' => null,
                'super_ot_to' => null,
                'is_holiday' => $isHoliday,
                'exception' => TimecardException::NO_PROFILE,
                'computed_at' => now(),
                'leave_type_id' => null,
                'leave_days' => 0,
            ];
        } else {
            $resolved = $this->profiles->resolve($employment, $profile);
            $shift = $resolved['shift'];

            $result = $this->calculator->calculate(
                $day,
                $shift,
                $resolved['breaks'],
                $resolved['ot_mode'],
                $resolved['late_deduction'],
                $punches,
                $resolved['evening_late'],
                $this->dayPayRules->forEmployment($employment, $day),
            );

            $coversSuperOt = $this->superOtAllowances->covers((int) $employment->company_id, $day);
            $superOtMinutes = $coversSuperOt ? $result->superOtMinutes : 0;
            $superOtStatus = $coversSuperOt ? $result->superOtStatus : null;
            $superOtFrom = $coversSuperOt ? $result->superOtFrom : null;
            $superOtTo = $coversSuperOt ? $result->superOtTo : null;

            $engine = [
                'company_id' => $employment->company_id,
                'employment_id' => $employment->id,
                'work_date' => $day,
                'pay_period_id' => $period->id,
                'shift_id' => $profile->shift_id,
                'first_in' => $result->firstIn?->format('Y-m-d H:i:s'),
                'last_out' => $result->lastOut?->format('Y-m-d H:i:s'),
                'punch_count' => $result->punchCount,
                'day_type' => $result->dayType,
                'day_value' => $result->dayValue,
                'short_leave' => $result->shortLeave,
                'late_in_minutes' => $result->lateInMinutes,
                'early_out_minutes' => $result->earlyOutMinutes,
                'ot_morning_minutes' => $result->otMorningMinutes,
                'ot_evening_minutes' => $result->otEveningMinutes,
                'super_ot_minutes' => $superOtMinutes,
                'super_ot_status' => $superOtStatus,
                'super_ot_from' => $superOtFrom?->format('Y-m-d H:i:s'),
                'super_ot_to' => $superOtTo?->format('Y-m-d H:i:s'),
                'is_holiday' => $isHoliday,
                'exception' => $result->exception,
                'computed_at' => now(),
                'leave_type_id' => null,
                'leave_days' => 0,
            ];
        }

        $leave = $this->leaveDays->forDay((int) $employment->id, $day);
        $engine['leave_type_id'] = $leave['leave_type_id'] ?? null;
        $engine['leave_days'] = $leave['days'] ?? 0;

        if ($existing !== null) {
            $oldOt = (int) $existing->ot_morning_minutes + (int) $existing->ot_evening_minutes;
            $newOt = (int) $engine['ot_morning_minutes'] + (int) $engine['ot_evening_minutes'];
            $oldLate = (int) $existing->late_in_minutes + (int) $existing->early_out_minutes;
            $newLate = (int) $engine['late_in_minutes'] + (int) $engine['early_out_minutes'];
            $previousApproved = $existing->ot_approved_minutes;
            $previousLateApproved = $existing->late_approved_minutes;
            $wasWaived = (bool) $existing->late_waived;
            $original = $existing->getAttributes();
            $existing->fill($engine);
            if ($oldOt !== $newOt) {
                $existing->ot_approved_minutes = null;
                $existing->ot_decided_by = null;
                $existing->ot_decided_at = null;
            }
            if ($oldLate !== $newLate) {
                $existing->late_approved_minutes = null;
                $existing->late_decided_by = null;
                $existing->late_decided_at = null;
            }
            if ($wasWaived && $oldLate !== $newLate) {
                $existing->late_waived = false;
            }
            $meaningful = array_diff(array_keys($existing->getDirty()), ['computed_at', 'updated_at']);
            if ($meaningful === []) {
                $existing->setRawAttributes($original);

                return $existing;
            }
            $existing->save();

            if ($oldOt !== $newOt && $previousApproved !== null) {
                TimecardDecisionLog::query()->create([
                    'timecard_id' => $existing->id,
                    'employment_id' => $existing->employment_id,
                    'work_date' => $day,
                    'kind' => DecisionLogKind::OT_CLEARED->value,
                    'old_value' => $previousApproved,
                    'new_value' => null,
                    'reason' => 'Computed OT changed',
                    'user_id' => null,
                    'created_at' => now(),
                ]);
            }

            if ($oldLate !== $newLate && $previousLateApproved !== null) {
                TimecardDecisionLog::query()->create([
                    'timecard_id' => $existing->id,
                    'employment_id' => $existing->employment_id,
                    'work_date' => $day,
                    'kind' => DecisionLogKind::LATE_CLEARED->value,
                    'old_value' => $previousLateApproved,
                    'new_value' => null,
                    'reason' => 'Computed late changed',
                    'user_id' => null,
                    'created_at' => now(),
                ]);
            }

            if ($wasWaived && $oldLate !== $newLate) {
                TimecardDecisionLog::query()->create([
                    'timecard_id' => $existing->id,
                    'employment_id' => $existing->employment_id,
                    'work_date' => $day,
                    'kind' => DecisionLogKind::LATE_RESTORED->value,
                    'old_value' => 0,
                    'new_value' => $newLate,
                    'reason' => 'Computed late changed',
                    'user_id' => null,
                    'created_at' => now(),
                ]);
            }

            $this->rememberCard($existing);

            return $existing;
        }

        $row = Timecard::withoutGlobalScopes()->create($engine);
        $this->rememberCard($row);

        return $row;
    }

    public function computeRange(int $companyId, \DateTimeInterface|string $from, \DateTimeInterface|string $to, ?array $employmentIds = null): int
    {
        // Day × employee loops routinely exceed PHP's default 30s request limit.
        set_time_limit(0);

        $fromDate = Carbon::parse($from, config('app.timezone'))->startOfDay();
        $toDate = Carbon::parse($to, config('app.timezone'))->startOfDay();
        $today = Carbon::now(config('app.timezone'))->startOfDay();
        if ($toDate->gt($today)) {
            $toDate = $today->copy();
        }

        $written = 0;
        $cursor = $fromDate->copy();

        while ($cursor->lte($toDate)) {
            $day = $cursor->toDateString();
            $employments = $this->punchEmploymentsFor($companyId, $day, $employmentIds);

            foreach ($employments as $employment) {
                try {
                    $row = $this->compute($employment, $day);
                    if ($row !== null) {
                        $written++;
                    }
                } catch (\Throwable $e) {
                    Log::error('Timecard compute failed', [
                        'employment_id' => $employment->id,
                        'work_date' => $day,
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            $cursor->addDay();
        }

        return $written;
    }

    /** @param  list<int>|null  $employmentIds */
    private function punchEmploymentsFor(int $companyId, string $day, ?array $employmentIds): Collection
    {
        $query = Employment::query()
            ->where('company_id', $companyId)
            ->whereDate('hire_date', '<=', $day)
            ->where(function ($q) use ($day) {
                $q->whereNull('exit_date')->orWhereDate('exit_date', '>=', $day);
            });

        if ($employmentIds !== null) {
            $query->whereIn('id', $employmentIds);
        }

        return $query->orderBy('id')->get()->filter(function (Employment $e) use ($day) {
            $profile = $this->profiles->on($e, $day);
            if ($profile === null) {
                return false;
            }

            return $profile->attendance_mode === AttendanceMode::PUNCH;
        })->values();
    }

    private function deleteUnlockedRow(int $employmentId, string $day): void
    {
        Timecard::withoutGlobalScopes()
            ->where('employment_id', $employmentId)
            ->where('work_date', $day)
            ->delete();

        if ($this->prime !== null && $this->prime['day'] === $day) {
            $this->prime['cards'][$employmentId] = null;
        }
    }

    private function company(int $companyId): Company
    {
        if (isset($this->companies[$companyId])) {
            return $this->companies[$companyId];
        }

        return $this->companies[$companyId] = Company::query()->findOrFail($companyId);
    }

    private function attachPrimedCategory(Employment $employment): void
    {
        $primed = $this->prime['employments'][(int) $employment->id] ?? null;
        if ($primed instanceof Employment && $primed->relationLoaded('employeeCategory')) {
            $employment->setRelation('employeeCategory', $primed->employeeCategory);
        }
    }

    /** @return Collection<int, AttendanceAdjustment>|null */
    private function primedAdjustments(int $employmentId, string $workDate): ?Collection
    {
        if ($this->prime === null || $this->prime['day'] !== $workDate || ! array_key_exists($employmentId, $this->prime['adjustments'])) {
            return null;
        }

        return $this->prime['adjustments'][$employmentId];
    }

    /** @return Collection<int, Punch>|null */
    private function primedPunches(int $employmentId, string $workDate): ?Collection
    {
        if ($this->prime === null || $this->prime['day'] !== $workDate || ! array_key_exists($employmentId, $this->prime['punches'])) {
            return null;
        }

        return collect($this->prime['punches'][$employmentId]);
    }

    private function primeHas(int $employmentId, string $workDate): bool
    {
        return $this->prime !== null
            && $this->prime['day'] === $workDate
            && array_key_exists($employmentId, $this->prime['cards']);
    }

    private function rememberCard(Timecard $card): void
    {
        if ($this->prime === null) {
            return;
        }

        $day = $card->work_date instanceof \DateTimeInterface
            ? $card->work_date->format('Y-m-d')
            : (string) $card->work_date;
        if ($this->prime['day'] !== $day) {
            return;
        }

        $this->prime['cards'][(int) $card->employment_id] = $card;
    }
}
