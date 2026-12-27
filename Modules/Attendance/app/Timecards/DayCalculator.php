<?php

namespace Modules\Attendance\Timecards;

use Carbon\CarbonImmutable;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Enums\SuperOtStatus;
use Modules\Attendance\Enums\TimecardException;
use Modules\Attendance\Models\Shift;

final class DayCalculator
{
    /**
     * @param  array<int, array{start: string, end: string, paid: bool}>  $breaks  times as 'H:i' or 'H:i:s'
     * @param  array<int, \DateTimeInterface>  $punches  any order; duplicates allowed
     */
    public function calculate(string $workDate, Shift $shift, array $breaks, OtMode $otMode, bool $lateDeduction, array $punches, bool $eveningLate = true, ?DayPayRules $payRules = null): DayResult
    {
        $unique = $this->uniqueSorted($punches);
        $count = count($unique);

        if ($count === 0) {
            return $this->empty(DayType::NONE, 0.0, false, null, null, 0, null);
        }

        $first = CarbonImmutable::instance($unique[0])->timezone($this->timezone());
        $last = CarbonImmutable::instance($unique[$count - 1])->timezone($this->timezone());
        $minPresence = $this->minPresenceSeconds();

        if ($count === 1 || $last->getTimestamp() - $first->getTimestamp() < $minPresence) {
            return $this->empty(DayType::NONE, 0.0, false, $first, null, $count, TimecardException::MISSING_PUNCH);
        }

        // Attendance uses the hour and minute only. Stored first/last keep the real seconds.
        $firstMinute = $first->startOfMinute();
        $lastMinute = $last->startOfMinute();

        $start = $shift->at($workDate, 'start_time');
        $end = $shift->at($workDate, 'end_time');
        $lateFrom = $shift->at($workDate, 'late_from')->startOfMinute();
        $morningCutoff = $shift->at($workDate, 'morning_cutoff');
        $halfDayFrom = $shift->at($workDate, 'half_day_from');
        $earlyLeaveFrom = $shift->at($workDate, 'early_leave_from');

        $byCutoff = $firstMinute->lt($morningCutoff->addSeconds(60));

        [$dayType, $dayValue, $shortLeave, $exception] = $this->dayType(
            $firstMinute,
            $lastMinute,
            $byCutoff,
            $end,
            $halfDayFrom,
            $earlyLeaveFrom,
        );

        $lateIn = 0;
        if ($lateDeduction && $byCutoff && $firstMinute->gt($lateFrom)) {
            $lateIn = intdiv($firstMinute->getTimestamp() - $lateFrom->getTimestamp(), 60);
        }

        // Evening late: short-leave day (out from early_leave_from up to before end).
        // Gated by evening_late; late_deduction only controls morning late-in.
        $earlyOut = 0;
        if ($eveningLate && $shortLeave) {
            $earlyOut = (int) ceil(($end->getTimestamp() - $lastMinute->getTimestamp()) / 60);
        }

        if ($payRules !== null) {
            [$dayType, $dayValue, $shortLeave, $lateIn, $earlyOut] = $this->applyPayGroupDayRules(
                $dayType,
                $dayValue,
                $shortLeave,
                $lateIn,
                $earlyOut,
                $firstMinute,
                $lastMinute,
                $start,
                $end,
                $payRules,
            );
        }

        $otMorning = 0;
        $otEvening = 0;
        $block = $this->otBlockMinutesFor($payRules);

        if (in_array($otMode, [OtMode::MORNING, OtMode::BOTH], true) && $firstMinute->lt($start)) {
            $gross = intdiv($start->getTimestamp() - $firstMinute->getTimestamp(), 60);
            $unpaid = $this->unpaidBreakOverlapMinutes($breaks, $workDate, $start, $firstMinute, $start);
            $otMorning = $this->roundDownToBlock(max(0, $gross - $unpaid), $block);
        }

        if (in_array($otMode, [OtMode::EVENING, OtMode::BOTH], true) && $lastMinute->gt($end)) {
            $otStart = $end;
            if ($payRules !== null && $payRules->otGraceMinutes !== null && $payRules->otGraceMinutes > 0) {
                $otStart = $end->addMinutes($payRules->otGraceMinutes);
            }
            if ($lastMinute->gt($otStart)) {
                $gross = intdiv($lastMinute->getTimestamp() - $otStart->getTimestamp(), 60);
                $unpaid = $this->unpaidBreakOverlapMinutes($breaks, $workDate, $start, $otStart, $lastMinute);
                $otEvening = $this->roundDownToBlock(max(0, $gross - $unpaid), $block);
            }
        }

        [$superOtMinutes, $superOtStatus, $superOtFrom, $superOtTo] = $this->superOt(
            $unique,
            $workDate,
            $start,
            $end,
            $otMode,
            $breaks,
            $block,
        );

        return new DayResult(
            $first,
            $last,
            $count,
            $dayType,
            $dayValue,
            $shortLeave,
            $lateIn,
            $earlyOut,
            $otMorning,
            $otEvening,
            $exception,
            $superOtMinutes,
            $superOtStatus,
            $superOtFrom,
            $superOtTo,
        );
    }

    /**
     * Super OT after shift end. Extra session: checkout at/after shift end, then later punches.
     * Continuous stay: last punch after shift end with no checkout gap.
     *
     * @param  list<\DateTimeInterface>  $punches
     * @param  array<int, array{start: string, end: string, paid: bool}>  $breaks
     * @return array{0: int, 1: ?SuperOtStatus, 2: ?CarbonImmutable, 3: ?CarbonImmutable}
     */
    private function superOt(
        array $punches,
        string $workDate,
        CarbonImmutable $shiftStart,
        CarbonImmutable $shiftEnd,
        OtMode $otMode,
        array $breaks,
        int $block,
    ): array {
        if (! in_array($otMode, [OtMode::EVENING, OtMode::BOTH], true)) {
            return [0, null, null, null];
        }

        $sorted = $this->uniqueByMinute($punches);
        if ($sorted === []) {
            return [0, null, null, null];
        }

        $lastPunch = $sorted[count($sorted) - 1];
        if (! $lastPunch->gt($shiftEnd)) {
            return [0, null, null, null];
        }

        $checkout = null;
        foreach ($sorted as $punch) {
            if ($punch->gte($shiftEnd) && $punch->lt($lastPunch)) {
                $checkout = $punch;
                break;
            }
        }

        if ($checkout !== null) {
            $afterGap = array_values(array_filter(
                $sorted,
                fn (CarbonImmutable $punch) => $punch->gt($checkout),
            ));
            if (count($afterGap) < 2) {
                return [0, SuperOtStatus::INCOMPLETE, $afterGap[0] ?? null, null];
            }

            $windowStart = $afterGap[0];
            $windowEnd = $afterGap[count($afterGap) - 1];
        } else {
            $windowStart = $shiftEnd;
            $windowEnd = $lastPunch;
        }

        $gross = intdiv($windowEnd->getTimestamp() - $windowStart->getTimestamp(), 60);
        $unpaid = $this->unpaidBreakOverlapMinutes($breaks, $workDate, $shiftStart, $windowStart, $windowEnd);
        $minutes = $this->roundDownToBlock(max(0, $gross - $unpaid), $block);

        return [$minutes, SuperOtStatus::COMPLETE, $windowStart, $windowEnd];
    }

    /**
     * @param  list<\DateTimeInterface>  $punches
     * @return list<CarbonImmutable>
     */
    private function uniqueByMinute(array $punches): array
    {
        $keyed = [];
        foreach ($punches as $punch) {
            $at = CarbonImmutable::instance($punch)->timezone($this->timezone())->startOfMinute();
            $keyed[$at->format('Y-m-d H:i')] = $at;
        }
        ksort($keyed);

        return array_values($keyed);
    }

    /**
     * @param  array<int, \DateTimeInterface>  $punches
     * @return list<\DateTimeInterface>
     */
    private function uniqueSorted(array $punches): array
    {
        $keyed = [];
        foreach ($punches as $punch) {
            $at = CarbonImmutable::instance($punch)->timezone($this->timezone());
            $keyed[$at->format('Y-m-d H:i:s')] = $at;
        }
        ksort($keyed);

        return array_values($keyed);
    }

    /**
     * @return array{0: DayType, 1: float, 2: bool, 3: int, 4: int}
     */
    private function applyPayGroupDayRules(
        DayType $dayType,
        float $dayValue,
        bool $shortLeave,
        int $lateIn,
        int $earlyOut,
        CarbonImmutable $first,
        CarbonImmutable $last,
        CarbonImmutable $start,
        CarbonImmutable $end,
        DayPayRules $payRules,
    ): array {
        $halfAfter = $payRules->halfDayLateMinutes;
        if ($halfAfter !== null && $halfAfter > 0) {
            $lateMinutes = $first->gt($start) ? intdiv($first->getTimestamp() - $start->getTimestamp(), 60) : 0;
            $earlyMinutes = $last->lt($end) ? (int) ceil(($end->getTimestamp() - $last->getTimestamp()) / 60) : 0;
            if ($lateMinutes > $halfAfter || $earlyMinutes > $halfAfter) {
                $dayType = DayType::HALF;
                $dayValue = 0.5;
                $shortLeave = false;
            }
        }

        $cap = $payRules->lateCapMinutes;
        if ($cap !== null && $cap > 0) {
            $lateIn = min($lateIn, $cap);
            $earlyOut = min($earlyOut, $cap);
        }

        return [$dayType, $dayValue, $shortLeave, $lateIn, $earlyOut];
    }

    /**
     * @return array{0: DayType, 1: float, 2: bool, 3: ?TimecardException}
     */
    private function dayType(
        CarbonImmutable $in,
        CarbonImmutable $out,
        bool $byCutoff,
        CarbonImmutable $end,
        CarbonImmutable $halfDayFrom,
        CarbonImmutable $earlyLeaveFrom,
    ): array {
        if ($byCutoff) {
            if (! $out->lt($end)) {
                return [DayType::FULL, 1.0, false, null];
            }
            if (! $out->lt($earlyLeaveFrom) && $out->lt($end)) {
                return [DayType::FULL, 1.0, true, null];
            }
            if (! $out->lt($halfDayFrom) && $out->lt($earlyLeaveFrom)) {
                return [DayType::HALF, 0.5, false, null];
            }

            return [DayType::NONE, 0.0, false, TimecardException::SHORT_PRESENCE];
        }

        if (! $out->lt($earlyLeaveFrom)) {
            return [DayType::HALF, 0.5, false, null];
        }
        if (! $out->lt($halfDayFrom) && $out->lt($earlyLeaveFrom)) {
            return [DayType::SHORT, 0.25, false, null];
        }

        return [DayType::NONE, 0.0, false, TimecardException::SHORT_PRESENCE];
    }

    /**
     * @param  array<int, array{start: string, end: string, paid: bool}>  $breaks
     */
    private function unpaidBreakOverlapMinutes(
        array $breaks,
        string $workDate,
        CarbonImmutable $shiftStart,
        CarbonImmutable $windowStart,
        CarbonImmutable $windowEnd,
    ): int {
        $total = 0;
        foreach ($breaks as $break) {
            if (! empty($break['paid'])) {
                continue;
            }

            [$bStart, $bEnd] = $this->breakWindow($workDate, $shiftStart, (string) $break['start'], (string) $break['end']);
            $overlapStart = $bStart->max($windowStart);
            $overlapEnd = $bEnd->min($windowEnd);
            if ($overlapEnd->gt($overlapStart)) {
                $total += intdiv($overlapEnd->getTimestamp() - $overlapStart->getTimestamp(), 60);
            }
        }

        return $total;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function breakWindow(string $workDate, CarbonImmutable $shiftStart, string $start, string $end): array
    {
        $tz = $this->timezone();
        $bStart = CarbonImmutable::parse($workDate.' '.$start, $tz);
        $bEnd = CarbonImmutable::parse($workDate.' '.$end, $tz);

        // A break whose start is earlier than shift start is on the next calendar day.
        if ($bStart->lt($shiftStart)) {
            $bStart = $bStart->addDay();
            $bEnd = $bEnd->addDay();
        }

        return [$bStart, $bEnd];
    }

    private function roundDownToBlock(int $minutes, int $block): int
    {
        if ($block <= 0) {
            return $minutes;
        }

        return intdiv($minutes, $block) * $block;
    }

    private function empty(
        DayType $type,
        float $value,
        bool $short,
        ?CarbonImmutable $first,
        ?CarbonImmutable $last,
        int $count,
        ?TimecardException $exception,
    ): DayResult {
        return new DayResult($first, $last, $count, $type, $value, $short, 0, 0, 0, 0, $exception);
    }

    private function timezone(): string
    {
        if (! function_exists('app') || ! app()->bound('config')) {
            return 'Asia/Colombo';
        }

        return (string) config('app.timezone');
    }

    private function minPresenceSeconds(): int
    {
        if (! function_exists('app') || ! app()->bound('config')) {
            return 60;
        }

        return (int) config('attendance.min_presence_seconds', 60);
    }

    public function otBlockMinutesFor(?DayPayRules $payRules): int
    {
        if ($payRules !== null && $payRules->otGraceMinutes !== null && $payRules->otGraceMinutes > 0) {
            return $payRules->otGraceMinutes;
        }

        return $this->otBlockMinutes();
    }

    private function otBlockMinutes(): int
    {
        if (! function_exists('app') || ! app()->bound('config')) {
            return 30;
        }

        return (int) config('attendance.ot_block_minutes', 30);
    }
}
