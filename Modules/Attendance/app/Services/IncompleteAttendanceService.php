<?php

namespace Modules\Attendance\Services;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Exceptions\InvalidPunch;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Timecards\WorkDate;

final class IncompleteAttendanceService
{
    public function __construct(
        private readonly DailyAttendanceReportService $reports,
        private readonly TimecardService $timecards,
        private readonly AdjustmentService $adjustments,
        private readonly MonthPunchService $months,
    ) {}

    /**
     * @return list<array{
     *     employment_id: int,
     *     date: string,
     *     section: string,
     *     employee_no: string,
     *     name: string,
     *     status: string,
     *     in: string,
     *     out: string,
     *     in_id: int|null,
     *     out_id: int|null,
     *     in_original: string,
     *     out_original: string,
     *     super_ot_first: string,
     *     super_ot_last: string,
     *     super_ot_last_id: int|null,
     *     super_ot_last_original: string
     * }>
     */
    public function list(string $from, string $to): array
    {
        [$from, $to] = $this->safeRange($from, $to);
        $rows = [];

        foreach ($this->datesInRange($from, $to) as $date) {
            $report = $this->reports->buildIncomplete($date);
            foreach ($report['groups'] as $group) {
                foreach ($group['employees'] as $employee) {
                    $employmentId = (int) $employee['employment_id'];
                    $slots = $this->slots($employmentId, $date);
                    $rows[] = [
                        'employment_id' => $employmentId,
                        'date' => $date,
                        'section' => (string) $group['name'],
                        'employee_no' => (string) $employee['employee_no'],
                        'name' => (string) $employee['name'],
                        'status' => (string) $employee['status'],
                        'in' => $slots['in'],
                        'out' => $slots['out'],
                        'in_id' => $slots['in_id'],
                        'out_id' => $slots['out_id'],
                        'in_original' => $slots['in'],
                        'out_original' => $slots['out'],
                        'super_ot_first' => $this->clockFromReport((string) ($employee['super_ot_first'] ?? '')),
                        'super_ot_last' => $this->clockFromReport((string) ($employee['super_ot_last'] ?? '')),
                        'super_ot_last_id' => $slots['super_ot_last_id'],
                        'super_ot_last_original' => $this->clockFromReport((string) ($employee['super_ot_last'] ?? '')),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function save(array $rows, User $by): string
    {
        return $this->months->saveIncomplete($rows, $by);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function safeRange(string $from, string $to): array
    {
        $from = $this->safeDate($from);
        $to = $this->safeDate($to);

        if ($to < $from) {
            return [$to, $from];
        }

        return [$from, $to];
    }

    public function previousDate(): string
    {
        return Carbon::now(config('app.timezone'))->subDay()->toDateString();
    }

    /**
     * @return array{in: string, out: string, in_id: int|null, out_id: int|null, super_ot_last_id: int|null}
     */
    private function slots(int $employmentId, string $date): array
    {
        $effective = $this->timecards->effectivePunches($employmentId, $date);
        $first = $effective[0] ?? null;
        $last = count($effective) > 1 ? $effective[count($effective) - 1] : null;
        $card = Timecard::query()
            ->where('employment_id', $employmentId)
            ->whereDate('work_date', $date)
            ->first();

        [$windowFrom, $windowTo] = WorkDate::window($date);
        $rawPunches = Punch::query()
            ->where('employment_id', $employmentId)
            ->where('resolution', PunchResolution::RESOLVED)
            ->where('punched_at', '>=', $windowFrom->format('Y-m-d H:i:s'))
            ->where('punched_at', '<', $windowTo->format('Y-m-d H:i:s'))
            ->orderBy('punched_at')
            ->get();

        $voided = $this->adjustments->approvedFor($employmentId, $date)
            ->filter(fn (AttendanceAdjustment $adjustment) => in_array(
                $adjustment->type,
                [AdjustmentType::VOID_PUNCH, AdjustmentType::CHANGE_PUNCH],
                true,
            ))
            ->pluck('punch_id')
            ->filter()
            ->all();

        /** @var Collection<int, Punch> $rawDay */
        $rawDay = $rawPunches
            ->reject(fn (Punch $punch) => in_array($punch->id, $voided, true))
            ->values();

        return [
            'in' => $this->clockTime($first),
            'out' => $this->clockTime($last),
            'in_id' => $this->rawIdMatching($rawDay, $first),
            'out_id' => $this->rawIdMatching($rawDay, $last),
            'super_ot_last_id' => $this->rawIdMatching($rawDay, $card?->super_ot_to !== null
                ? CarbonImmutable::parse($card->super_ot_to)
                : null),
        ];
    }

    private function clockFromReport(string $time): string
    {
        if ($time === '') {
            return '';
        }

        return strlen($time) === 5 ? $time.':00' : $time;
    }

    /** @param  Collection<int, Punch>  $rawDay */
    private function rawIdMatching(Collection $rawDay, ?CarbonImmutable $at): ?int
    {
        if ($at === null) {
            return null;
        }

        $match = $rawDay->first(
            fn (Punch $punch) => CarbonImmutable::parse($punch->punched_at, config('app.timezone'))->equalTo($at)
        );

        return $match !== null ? (int) $match->id : null;
    }

    private function clockTime(?CarbonImmutable $at): string
    {
        if ($at === null) {
            return '';
        }

        return $at->timezone(config('app.timezone'))->format('H:i:s');
    }

    /** @return list<string> */
    private function datesInRange(string $from, string $to): array
    {
        $dates = [];
        $cursor = CarbonImmutable::parse($from, config('app.timezone'))->startOfDay();
        $end = CarbonImmutable::parse($to, config('app.timezone'))->startOfDay();

        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $dates;
    }

    private function safeDate(string $date): string
    {
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', trim($date), config('app.timezone'));
        if ($parsed === false) {
            throw new InvalidPunch('Choose a date.');
        }

        return $parsed->toDateString();
    }
}
