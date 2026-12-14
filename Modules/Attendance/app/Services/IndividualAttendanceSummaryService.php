<?php

namespace Modules\Attendance\Services;

use Carbon\Carbon;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\TimecardException;
use Modules\Attendance\Models\Timecard;
use Modules\CoreHr\Models\Employment;
use RuntimeException;

final class IndividualAttendanceSummaryService
{
    /**
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>, totals: array<string, string>}
     */
    public function run(int $employmentId, string $from, string $to): array
    {
        [$from, $to] = $this->normalizeRange($from, $to);

        $employment = Employment::query()->with('person')->find($employmentId);
        if ($employment === null) {
            throw new RuntimeException('Select an employee.');
        }

        $cards = Timecard::query()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->get()
            ->keyBy(fn (Timecard $card) => $card->work_date->toDateString());

        $rows = [];
        $workedDays = 0.0;
        $lateMinutes = 0;
        $otMinutes = 0;
        $cursor = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        while ($cursor->lte($end)) {
            $date = $cursor->toDateString();
            /** @var Timecard|null $card */
            $card = $cards->get($date);
            $ot = $card === null ? 0 : (int) $card->ot_morning_minutes + (int) $card->ot_evening_minutes;
            $late = $card === null ? 0 : (int) $card->late_in_minutes + (int) $card->early_out_minutes;
            if ($card !== null) {
                $workedDays += (float) $card->day_value;
                $lateMinutes += $late;
                $otMinutes += $ot;
            }

            $rows[] = [
                $date,
                $this->dayLabel($card),
                $card?->first_in?->timezone(config('app.timezone'))->format('H:i'),
                $card?->last_out?->timezone(config('app.timezone'))->format('H:i'),
                $card === null ? null : number_format((float) $card->day_value, 2, '.', ''),
                $card === null ? null : (string) $late,
                $card === null ? null : number_format($ot / 60, 2, '.', ''),
            ];
            $cursor->addDay();
        }

        $name = (string) ($employment->person?->displayCallingName() ?? '');
        $title = 'Attendance summary — '.$employment->employee_no.' '.$name.' ('.$from.' to '.$to.')';

        $rows[] = [
            'Totals',
            null,
            null,
            null,
            number_format($workedDays, 2, '.', ''),
            (string) $lateMinutes,
            number_format($otMinutes / 60, 2, '.', ''),
        ];

        return [
            'title' => $title,
            'headings' => ['Date', 'Day type', 'First in', 'Last out', 'Day value', 'Late minutes', 'OT hours'],
            'rows' => $rows,
            'totals' => [
                'worked_days' => number_format($workedDays, 2, '.', ''),
                'late_minutes' => (string) $lateMinutes,
                'ot_hours' => number_format($otMinutes / 60, 2, '.', ''),
            ],
        ];
    }

    private function dayLabel(?Timecard $card): ?string
    {
        if ($card === null) {
            return null;
        }

        return match ($card->exception) {
            TimecardException::MISSING_PUNCH => 'Missing punch',
            TimecardException::NO_PROFILE => 'No time profile',
            TimecardException::SHORT_PRESENCE => 'Too little presence',
            default => match ($card->day_type) {
                DayType::FULL => 'Full',
                DayType::HALF => 'Half',
                DayType::SHORT => 'Short',
                default => 'None',
            },
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function normalizeRange(string $from, string $to): array
    {
        try {
            $start = Carbon::parse($from)->toDateString();
            $end = Carbon::parse($to)->toDateString();
        } catch (\Throwable) {
            throw new RuntimeException('Enter a valid date range.');
        }

        if ($end < $start) {
            return [$end, $start];
        }

        return [$start, $end];
    }
}
