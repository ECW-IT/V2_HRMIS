<?php

namespace Modules\Attendance\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Exceptions\AttendanceNotActive;
use Modules\Attendance\Exceptions\InvalidAdjustment;
use Modules\Attendance\Exceptions\InvalidPunch;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Models\Device;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Timecards\WorkDate;
use Modules\Calendar\Services\HolidayService;
use Modules\CoreHr\Models\Assignment;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Services\OrgUnitService;

final class MonthPunchService
{
    private const REASON = 'Attendance edit from month entry';

    public function __construct(
        private readonly HolidayService $holidays,
        private readonly OrgUnitService $orgUnits,
        private readonly AdjustmentService $adjustments,
        private readonly TimecardService $timecards,
    ) {}

    /**
     * @return array{
     *     locked: bool,
     *     rows: list<array{
     *         employment_id: int,
     *         employee_no: string,
     *         name: string,
     *         enrolment_missing: bool,
     *         days: list<array{
     *             date: string,
     *             in: string,
     *             out: string,
     *             in_id: int|null,
     *             out_id: int|null,
     *             in_original: string,
     *             out_original: string,
     *             holiday: string
     *         }>
     *     }>
     * }
     */
    public function load(string $mode, string $month, string $employeeNo, ?int $departmentId): array
    {
        $start = $this->monthStart($month);
        $employments = $mode === 'department'
            ? $this->departmentEmployments($departmentId, $start)
            : $this->oneEmployment($employeeNo);

        if ($employments === []) {
            throw new InvalidPunch($mode === 'department'
                ? 'No employees are assigned to that department for this month.'
                : 'No employee has that number.');
        }

        $companyId = (int) $employments[0]->company_id;
        $end = $start->endOfMonth()->startOfDay();
        $holidayNames = [];
        foreach ($this->holidays->between($companyId, $start, $end) as $date => $holiday) {
            $holidayNames[$date] = $holiday->name;
        }

        $rows = [];
        foreach ($employments as $employment) {
            $rows[] = $this->row($employment, $start, $end, $holidayNames);
        }

        return [
            'locked' => $this->timecards->isLocked($companyId, $start->toDateString()),
            'rows' => $rows,
        ];
    }

    /**
     * @return array{
     *     locked: bool,
     *     holiday: string,
     *     rows: list<array{
     *         employment_id: int,
     *         employee_no: string,
     *         name: string,
     *         enrolment_missing: bool,
     *         days: list<array{
     *             date: string,
     *             in: string,
     *             out: string,
     *             in_id: int|null,
     *             out_id: int|null,
     *             in_original: string,
     *             out_original: string,
     *             holiday: string
     *         }>
     *     }>
     * }
     */
    public function loadDay(string $date, ?int $departmentId): array
    {
        $day = $this->dayStart($date);
        $employments = $this->dayEmployments($day, $departmentId);

        if ($employments === []) {
            throw new InvalidPunch($departmentId === null
                ? 'No employees are assigned for this date.'
                : 'No employees are assigned to that department for this date.');
        }

        $companyId = (int) $employments[0]->company_id;
        $holiday = $this->holidays->on($companyId, $day);
        $holidayName = $holiday?->name ?? '';
        $holidayNames = [$day->toDateString() => $holidayName];

        $rows = [];
        foreach ($employments as $employment) {
            $rows[] = $this->row($employment, $day, $day, $holidayNames);
        }

        return [
            'locked' => $this->timecards->isLocked($companyId, $day->toDateString()),
            'holiday' => $holidayName,
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<array{
     *     employment_id: int,
     *     employee_no: string,
     *     name: string,
     *     enrolment_missing: bool,
     *     days: list<array{
     *         date: string,
     *         in: string,
     *         out: string,
     *         in_id: int|null,
     *         out_id: int|null,
     *         in_original: string,
     *         out_original: string,
     *         holiday: string
     *     }>
     * }>  $rows
     */
    public function save(string $month, array $rows, User $by): string
    {
        $start = $this->monthStart($month);
        if ($rows === []) {
            throw new InvalidPunch('Load a month before saving.');
        }

        $skipped = [];
        $problems = [];
        $pending = 0;

        foreach ($rows as $row) {
            $employment = Employment::query()->find($row['employment_id']);
            if ($employment === null) {
                continue;
            }

            if ($this->placement($employment, $start) === null) {
                $skipped[] = $row['employee_no'].' '.$row['name'];

                continue;
            }

            foreach ($row['days'] as $day) {
                try {
                    if (! $employment->isAttendanceActiveOn($day['date'])) {
                        $inChanged = $this->normalize((string) ($day['in'] ?? '')) !== $this->normalize((string) ($day['in_original'] ?? ''));
                        $outChanged = $this->normalize((string) ($day['out'] ?? '')) !== $this->normalize((string) ($day['out_original'] ?? ''));
                        if ($inChanged || $outChanged) {
                            throw new AttendanceNotActive('Attendance is not active for this employee on this date.');
                        }

                        continue;
                    }
                    $pending += $this->applySlot(
                        $employment,
                        $day['date'],
                        $day['in_id'] ?? null,
                        (string) ($day['in_original'] ?? ''),
                        (string) ($day['in'] ?? ''),
                        $by,
                    );
                    $pending += $this->applySlot(
                        $employment,
                        $day['date'],
                        $day['out_id'] ?? null,
                        (string) ($day['out_original'] ?? ''),
                        (string) ($day['out'] ?? ''),
                        $by,
                    );
                } catch (InvalidPunch|AttendanceNotActive|InvalidAdjustment|AuthorizationException $e) {
                    $problems[] = $row['employee_no'].' '.$day['date'].': '.$e->getMessage();
                }
            }
        }

        $message = 'Month saved.';
        if ($pending > 0) {
            $message .= ' '.$pending.' '.($pending === 1 ? 'adjustment' : 'adjustments').' submitted for approval.';
        }
        if ($skipped !== []) {
            $message .= ' Skipped (no fingerprint enrolment): '.implode(', ', $skipped).'.';
        }
        if ($problems !== []) {
            $message .= ' '.implode(' ', $problems);
        }

        return $message;
    }

    /**
     * @param  list<array{
     *     employment_id: int,
     *     employee_no: string,
     *     date: string,
     *     in: string,
     *     out: string,
     *     in_id: int|null,
     *     out_id: int|null,
     *     in_original: string,
     *     out_original: string
     * }>  $rows
     */
    public function saveIncomplete(array $rows, User $by): string
    {
        if ($rows === []) {
            throw new InvalidPunch('Load incomplete attendance before saving.');
        }

        $pending = 0;
        $problems = [];

        foreach ($rows as $row) {
            $employment = Employment::query()->find($row['employment_id']);
            if ($employment === null) {
                continue;
            }

            $date = (string) ($row['date'] ?? '');

            try {
                if (! $employment->isAttendanceActiveOn($date)) {
                    $inChanged = $this->normalize((string) ($row['in'] ?? '')) !== $this->normalize((string) ($row['in_original'] ?? ''));
                    $outChanged = $this->normalize((string) ($row['out'] ?? '')) !== $this->normalize((string) ($row['out_original'] ?? ''));
                    $superOtChanged = $this->normalize((string) ($row['super_ot_last'] ?? '')) !== $this->normalize((string) ($row['super_ot_last_original'] ?? ''));
                    if ($inChanged || $outChanged || $superOtChanged) {
                        throw new AttendanceNotActive('Attendance is not active for this employee on this date.');
                    }

                    continue;
                }

                $pending += $this->applySlot(
                    $employment,
                    $date,
                    $row['in_id'] ?? null,
                    (string) ($row['in_original'] ?? ''),
                    (string) ($row['in'] ?? ''),
                    $by,
                );
                $pending += $this->applySlot(
                    $employment,
                    $date,
                    $row['out_id'] ?? null,
                    (string) ($row['out_original'] ?? ''),
                    (string) ($row['out'] ?? ''),
                    $by,
                );
                if (array_key_exists('super_ot_last', $row)) {
                    $pending += $this->applySlot(
                        $employment,
                        $date,
                        $row['super_ot_last_id'] ?? null,
                        (string) ($row['super_ot_last_original'] ?? ''),
                        (string) ($row['super_ot_last'] ?? ''),
                        $by,
                    );
                }
            } catch (InvalidPunch|AttendanceNotActive|InvalidAdjustment|AuthorizationException $e) {
                $problems[] = $row['employee_no'].' '.$date.': '.$e->getMessage();
            }
        }

        $message = 'Incomplete attendance saved.';
        if ($pending > 0) {
            $message .= ' '.$pending.' '.($pending === 1 ? 'adjustment' : 'adjustments').' submitted for approval.';
        }
        if ($problems !== []) {
            $message .= ' '.implode(' ', $problems);
        }

        return $message;
    }

    /**
     * @param  array<string, string>  $holidayNames
     * @return array{
     *     employment_id: int,
     *     employee_no: string,
     *     name: string,
     *     enrolment_missing: bool,
     *     days: list<array{
     *         date: string,
     *         in: string,
     *         out: string,
     *         in_id: int|null,
     *         out_id: int|null,
     *         in_original: string,
     *         out_original: string,
     *         holiday: string
     *     }>
     * }
     */
    private function row(Employment $employment, CarbonImmutable $start, CarbonImmutable $end, array $holidayNames): array
    {
        $windowFrom = WorkDate::window($start->toDateString())[0];
        $windowTo = WorkDate::window($end->toDateString())[1];

        $rawPunches = Punch::query()
            ->where('employment_id', $employment->id)
            ->where('resolution', PunchResolution::RESOLVED)
            ->where('punched_at', '>=', $windowFrom->format('Y-m-d H:i:s'))
            ->where('punched_at', '<', $windowTo->format('Y-m-d H:i:s'))
            ->orderBy('punched_at')
            ->get();

        $moves = AttendanceAdjustment::query()
            ->where('employment_id', $employment->id)
            ->where('type', AdjustmentType::MOVE_PUNCH)
            ->where('status', AdjustmentStatus::APPROVED)
            ->whereNotNull('punch_id')
            ->get();
        $movedTo = [];
        foreach ($moves as $move) {
            $movedTo[(int) $move->punch_id] = $move->work_date->toDateString();
        }

        $incomingIds = array_keys(array_filter(
            $movedTo,
            fn (string $date) => $date >= $start->toDateString() && $date <= $end->toDateString(),
        ));
        if ($incomingIds !== []) {
            $incoming = Punch::query()
                ->where('employment_id', $employment->id)
                ->where('resolution', PunchResolution::RESOLVED)
                ->whereIn('id', $incomingIds)
                ->get();
            $rawPunches = $rawPunches->concat($incoming)->unique('id')->sortBy('punched_at')->values();
        }

        $rawByDate = [];
        foreach ($rawPunches as $punch) {
            $rawByDate[$movedTo[(int) $punch->id] ?? WorkDate::of($punch->punched_at)][] = $punch;
        }

        $days = [];
        $cursor = $start;
        while ($cursor->lte($end)) {
            $date = $cursor->toDateString();
            $effective = $this->timecards->effectivePunches((int) $employment->id, $date);
            $first = $effective[0] ?? null;
            $last = count($effective) > 1 ? $effective[count($effective) - 1] : null;
            $inTime = $this->clockTime($first);
            $outTime = $this->clockTime($last);

            $voided = $this->adjustments->approvedFor((int) $employment->id, $date)
                ->filter(fn (AttendanceAdjustment $adjustment) => in_array(
                    $adjustment->type,
                    [AdjustmentType::VOID_PUNCH, AdjustmentType::CHANGE_PUNCH],
                    true,
                ))
                ->pluck('punch_id')
                ->filter()
                ->all();

            $rawDay = collect($rawByDate[$date] ?? [])
                ->reject(fn (Punch $punch) => in_array($punch->id, $voided, true))
                ->values();

            $days[] = [
                'date' => $date,
                'in' => $inTime,
                'out' => $outTime,
                'in_id' => $this->rawIdMatching($rawDay, $first),
                'out_id' => $this->rawIdMatching($rawDay, $last),
                'in_original' => $inTime,
                'out_original' => $outTime,
                'holiday' => $holidayNames[$date] ?? '',
            ];
            $cursor = $cursor->addDay();
        }

        return [
            'employment_id' => $employment->id,
            'employee_no' => (string) $employment->employee_no,
            'name' => (string) ($employment->person?->displayCallingName() ?? ''),
            'enrolment_missing' => $this->placement($employment, $start) === null,
            'days' => $days,
        ];
    }

    /** @param  Collection<int, Punch>  $rawDay */
    private function rawIdMatching($rawDay, ?CarbonImmutable $at): ?int
    {
        if ($at === null) {
            return null;
        }

        $match = $rawDay->first(
            fn (Punch $punch) => CarbonImmutable::parse($punch->punched_at, config('app.timezone'))->equalTo($at)
        );

        return $match !== null ? (int) $match->id : null;
    }

    /** @return array{device: Device, device_user_id: int}|null */
    private function placement(Employment $employment, CarbonImmutable $on): ?array
    {
        $day = $on->toDateString();
        $enrolment = BiometricEnrolment::query()
            ->where('employment_id', $employment->id)
            ->whereDate('valid_from', '<=', $day)
            ->where(function ($query) use ($day): void {
                $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day);
            })
            ->orderByDesc('valid_from')
            ->first();

        if ($enrolment === null) {
            return null;
        }

        $device = Device::query()
            ->where('device_group', $enrolment->device_group)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($device === null) {
            return null;
        }

        return ['device' => $device, 'device_user_id' => (int) $enrolment->device_user_id];
    }

    /** @return int Number of pending adjustments created */
    private function applySlot(
        Employment $employment,
        string $date,
        mixed $punchId,
        string $original,
        string $entered,
        User $by,
    ): int {
        $time = $this->normalize($entered);
        $was = $this->normalize($original);

        if ($time === $was) {
            return 0;
        }

        $id = is_numeric($punchId) ? (int) $punchId : null;
        $pending = 0;

        if ($time === '') {
            return $this->clearSlot($employment, $date, $id, $was, $by);
        }

        $punchedAt = $date.' '.$time;

        if ($id !== null) {
            $punch = Punch::query()->find($id);
            if ($punch !== null) {
                $this->adjustments->cancelPendingReplacement($punch, $by);

                return $this->countPending(
                    $this->adjustments->changePunch($punch, $punchedAt, self::REASON, $by, requireApproval: true)
                );
            }
        }

        if ($was !== '') {
            $this->adjustments->cancelPendingAt($employment, $date, $was, $by);

            $existingAdd = $this->approvedAddAt($employment, $date, $was);
            if ($existingAdd !== null) {
                return $this->countPending(
                    $this->adjustments->changeApprovedAdd($existingAdd, $punchedAt, self::REASON, $by, requireApproval: true)
                );
            }
        }

        $this->adjustments->cancelPendingAt($employment, $date, $time, $by);

        return $this->countPending(
            $this->adjustments->addPunch($employment, $punchedAt, self::REASON, $by, requireApproval: true)
        );
    }

    private function clearSlot(Employment $employment, string $date, ?int $punchId, string $was, User $by): int
    {
        if ($punchId !== null) {
            $punch = Punch::query()->find($punchId);
            if ($punch !== null) {
                return $this->countPending($this->adjustments->voidPunch($punch, self::REASON, $by, requireApproval: true));
            }
        }

        if ($was === '') {
            return 0;
        }

        $existingAdd = $this->approvedAddAt($employment, $date, $was);
        if ($existingAdd === null) {
            return 0;
        }

        $this->adjustments->cancel($existingAdd, $by);

        return 0;
    }

    private function approvedAddAt(Employment $employment, string $date, string $time): ?AttendanceAdjustment
    {
        $at = CarbonImmutable::parse($date.' '.$time, config('app.timezone'));
        $minuteStart = $at->format('Y-m-d H:i:00');
        $minuteEnd = $at->format('Y-m-d H:i:59');

        return AttendanceAdjustment::withoutGlobalScopes()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', $date)
            ->whereIn('type', [AdjustmentType::ADD_PUNCH, AdjustmentType::CHANGE_PUNCH])
            ->where('status', AdjustmentStatus::APPROVED)
            ->where('punched_at', '>=', $minuteStart)
            ->where('punched_at', '<=', $minuteEnd)
            ->orderBy('id')
            ->first();
    }

    private function countPending(AttendanceAdjustment $adjustment): int
    {
        return $adjustment->status === AdjustmentStatus::PENDING ? 1 : 0;
    }

    private function clockTime(?CarbonImmutable $at): string
    {
        if ($at === null) {
            return '';
        }

        return $at->timezone(config('app.timezone'))->format('H:i:s');
    }

    private function normalize(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{2}:\d{2}$/', $value) === 1) {
            return $value.':00';
        }

        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $value) === 1) {
            return $value;
        }

        throw new InvalidPunch('Enter times as HH:MM.');
    }

    private function monthStart(string $month): CarbonImmutable
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, config('app.timezone'));
        if ($start === false) {
            throw new InvalidPunch('Choose a month.');
        }

        return $start->startOfMonth();
    }

    private function dayStart(string $date): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', trim($date), config('app.timezone'));
        if ($day === false) {
            throw new InvalidPunch('Choose a date.');
        }

        return $day->startOfDay();
    }

    /** @return list<Employment> */
    private function oneEmployment(string $employeeNo): array
    {
        $employeeNo = trim($employeeNo);
        if ($employeeNo === '') {
            throw new InvalidPunch('Enter an employee number.');
        }

        $employment = Employment::query()->with('person')->where('employee_no', $employeeNo)->first();

        return $employment === null ? [] : [$employment];
    }

    /** @return list<Employment> */
    private function dayEmployments(CarbonImmutable $on, ?int $departmentId): array
    {
        if ($departmentId !== null) {
            return $this->departmentEmployments($departmentId, $on);
        }

        $ids = Assignment::query()
            ->effectiveOn($on->toDateString())
            ->pluck('employment_id');

        return Employment::query()
            ->with('person')
            ->whereIn('id', $ids)
            ->orderBy('employee_no')
            ->get()
            ->all();
    }

    /** @return list<Employment> */
    private function departmentEmployments(?int $departmentId, CarbonImmutable $on): array
    {
        if ($departmentId === null) {
            throw new InvalidPunch('Select a department.');
        }

        $department = OrgUnit::query()->find($departmentId);
        if ($department === null) {
            throw new InvalidPunch('Select a department.');
        }

        $ids = Assignment::query()
            ->effectiveOn($on->toDateString())
            ->whereIn('org_unit_id', $this->orgUnits->descendantIds($department))
            ->pluck('employment_id');

        return Employment::query()
            ->with('person')
            ->whereIn('id', $ids)
            ->orderBy('employee_no')
            ->get()
            ->all();
    }
}
