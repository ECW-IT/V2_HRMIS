<?php

namespace Modules\Attendance\Livewire;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Enums\TimecardException;
use Modules\Attendance\Exceptions\TimecardLocked;
use Modules\Attendance\Exports\DailyBoardExport;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Shift;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Services\DailyAttendanceReportService;
use Modules\Attendance\Services\OtApprovalService;
use Modules\Attendance\Services\TimecardService;
use Modules\Attendance\Support\AttendanceNav;
use Modules\Attendance\Timecards\WorkDate;
use Modules\Calendar\Services\HolidayService;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Support\OrgUnitOptions;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Services\OrgUnitService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailyBoard extends Component
{
    public string $from = '';

    public string $to = '';

    public string $orgUnitId = '';

    public string $shiftId = '';

    public string $status = '';

    public string $error = '';

    public string $notice = '';

    public function mount(): void
    {
        $this->authorize('timecard.view');
        $today = now()->toDateString();
        $this->from = $today;
        $this->to = $today;
    }

    public function applyFilters(): void
    {
        $this->authorize('timecard.view');
        $this->error = '';
        $this->notice = '';
        $this->safeRange();
    }

    public function completeDate(DailyAttendanceReportService $reports, OtApprovalService $overtime): void
    {
        $this->authorize('timecard.view');
        $this->authorize('ot.approve');
        $this->error = '';
        $this->notice = '';

        [$from, $to] = $this->safeRange();
        if ($from !== $to) {
            $this->error = 'Select a single date to complete.';

            return;
        }

        $incomplete = (int) ($this->incompleteReport($reports, $from, $to)['totals']['incomplete_count'] ?? 0);
        if ($incomplete > 0) {
            $this->error = 'Fix '.$incomplete.' incomplete attendance '
                .($incomplete === 1 ? 'row' : 'rows')
                .' before completing this date.';

            return;
        }

        $ids = $this->undecidedOtTimecardIds($from);
        if ($ids === []) {
            $this->notice = 'No undecided OT for this date.';

            return;
        }

        $result = $overtime->approveMany($ids, $this->user());
        $approved = (int) ($result['approved'] ?? 0);
        $skipped = count($result['skipped'] ?? []);
        $this->notice = 'OT approved '.$approved
            .($skipped > 0 ? '; skipped '.$skipped : '')
            .'.';
    }

    public function export(): BinaryFileResponse
    {
        $this->authorize('timecard.view');

        return Excel::download(new DailyBoardExport($this->build()['rows']), 'daily-board.xlsx');
    }

    public function downloadReport(DailyAttendanceReportService $reports): StreamedResponse
    {
        $this->authorize('timecard.view');
        [$from, $to] = $this->safeRange();
        $report = $this->absentReport($reports, $from, $to);
        $pdf = Pdf::loadView('attendance::pdf.daily-attendance-report', [
            'report' => $report,
        ])->setPaper('a4', 'portrait');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $this->reportFilename('employee-absent-report', $from, $to),
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function downloadAttendanceReport(DailyAttendanceReportService $reports): StreamedResponse
    {
        $this->authorize('timecard.view');
        [$from, $to] = $this->safeRange();
        $report = $this->presentReport($reports, $from, $to);
        $pdf = Pdf::loadView('attendance::pdf.daily-present-report', [
            'report' => $report,
        ])->setPaper('a4', 'portrait');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $this->reportFilename('employee-attendance-report', $from, $to),
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function downloadIncompleteReport(DailyAttendanceReportService $reports): StreamedResponse
    {
        $this->authorize('timecard.view');
        [$from, $to] = $this->safeRange();
        $report = $this->incompleteReport($reports, $from, $to);
        $pdf = Pdf::loadView('attendance::pdf.daily-incomplete-report', [
            'report' => $report,
        ])->setPaper('a4', 'portrait');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $this->reportFilename('incomplete-attendance-report', $from, $to),
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function render(): View
    {
        $this->authorize('timecard.view');
        $built = $this->build();
        [$from, $to] = $this->safeRange();
        $singleDay = $from === $to;
        $incompleteCount = $singleDay
            ? (int) ($this->incompleteReport(app(DailyAttendanceReportService::class), $from, $to)['totals']['incomplete_count'] ?? 0)
            : 0;
        $canComplete = Auth::user()?->can('ot.approve') === true
            && $singleDay
            && $incompleteCount === 0;
        $completeHint = ! Auth::user()?->can('ot.approve')
            ? 'OT approval permission required.'
            : (! $singleDay
                ? 'Select a single date to complete.'
                : ($incompleteCount > 0
                    ? 'Fix '.$incompleteCount.' incomplete '
                        .($incompleteCount === 1 ? 'row' : 'rows')
                        .' first.'
                    : ''));

        return view('attendance::livewire.daily-board', [
            'rows' => $built['rows'],
            'cards' => $built['cards'],
            'units' => OrgUnitOptions::forCompany(null),
            'shifts' => Shift::query()->where('is_active', true)->orderBy('code')->get(),
            'statuses' => ['In', 'Present', 'Absent', 'On leave', 'Incomplete', 'No time profile', 'Half', 'Short'],
            'canComplete' => $canComplete,
            'completeHint' => $completeHint,
            'incompleteCount' => $incompleteCount,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Time',
            'title' => 'Daily board',
            'moduleNav' => AttendanceNav::items('board'),
        ]);
    }

    /**
     * @return array{rows: list<array<string, string>>, cards: array<string, int>}
     */
    private function build(): array
    {
        [$from, $to] = $this->safeRange();
        $emptyCards = [
            'Present' => 0,
            'Absent' => 0,
            'On leave' => 0,
            'Incomplete' => 0,
            'Late' => 0,
            'No time profile' => 0,
        ];
        $rows = [];
        $cards = $emptyCards;

        foreach ($this->datesInRange($from, $to) as $date) {
            $day = $this->buildForDate($date);
            foreach ($day['cards'] as $label => $count) {
                $cards[$label] = ($cards[$label] ?? 0) + $count;
            }
            foreach ($day['rows'] as $row) {
                $rows[] = $row;
            }
        }

        return ['rows' => $rows, 'cards' => $cards];
    }

    /**
     * @return array{rows: list<array<string, string>>, cards: array<string, int>}
     */
    private function buildForDate(string $date): array
    {
        $employments = $this->employments($date);
        $emptyCards = [
            'Present' => 0,
            'Absent' => 0,
            'On leave' => 0,
            'Incomplete' => 0,
            'Late' => 0,
            'No time profile' => 0,
        ];

        if ($employments->isEmpty()) {
            return ['rows' => [], 'cards' => $emptyCards];
        }

        $ids = $employments->pluck('id')->all();
        [$windowFrom, $windowTo] = WorkDate::window($date);
        $isToday = $date === Carbon::now(config('app.timezone'))->toDateString();

        $punchCounts = Punch::query()
            ->whereIn('employment_id', $ids)
            ->where('resolution', PunchResolution::RESOLVED)
            ->where('punched_at', '>=', $windowFrom)
            ->where('punched_at', '<', $windowTo)
            ->groupBy('employment_id')
            ->selectRaw('employment_id, COUNT(*) as punch_count, MIN(punched_at) as first_at, MAX(punched_at) as last_at')
            ->get()
            ->keyBy('employment_id');

        $timecards = Timecard::query()
            ->whereIn('employment_id', $ids)
            ->whereDate('work_date', $date)
            ->get()
            ->keyBy('employment_id');

        $timecards = $this->syncStaleTimecards($employments, $date, $punchCounts, $timecards);

        $punchedIds = $punchCounts
            ->filter(fn ($row) => (int) ($row->punch_count ?? 0) > 0)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->voidLeaveWhenAttended($punchedIds, $date);

        $onLeave = LeaveRequest::query()
            ->whereIn('employment_id', $ids)
            ->whereDate('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->pluck('employment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $holidays = app(HolidayService::class);
        $holidayName = [];
        $rows = [];
        $cards = $emptyCards;

        foreach ($employments as $employment) {
            $profile = $employment->timeProfiles->first();
            $card = $timecards->get($employment->id);
            $counts = $punchCounts->get($employment->id);
            $punchCount = (int) ($counts->punch_count ?? 0);
            $noProfile = $profile === null;
            $lateIn = $card !== null ? (int) $card->late_in_minutes : 0;
            $earlyOut = $card !== null ? (int) $card->early_out_minutes : 0;
            $otMorning = $card !== null ? (int) $card->ot_morning_minutes : 0;
            $otEvening = $card !== null ? (int) $card->ot_evening_minutes : 0;
            $late = ($lateIn + $earlyOut) > 0;

            if (in_array((int) $employment->id, $onLeave, true) && $punchCount === 0) {
                $base = 'On leave';
            } elseif ($isToday) {
                $base = $punchCount >= 2 ? 'Present' : ($punchCount === 1 ? 'In' : 'Absent');
            } else {
                $base = $this->pastStatus($card);
            }

            $companyId = (int) $employment->company_id;
            if (! array_key_exists($companyId, $holidayName)) {
                $holidayName[$companyId] = $holidays->on($companyId, $date)?->name;
            }

            $status = $holidayName[$companyId] !== null
                ? $holidayName[$companyId].' · '.$base
                : $base;

            $assignment = $employment->assignments->first();
            $first = $isToday
                ? $this->clock($counts->first_at ?? null)
                : ($card?->first_in?->timezone(config('app.timezone'))->format('H:i') ?? '');
            $last = $isToday
                ? ($punchCount >= 2 ? $this->clock($counts->last_at ?? null) : '')
                : ($card?->last_out?->timezone(config('app.timezone'))->format('H:i') ?? '');

            if ($this->status !== '' && $this->status !== $base) {
                continue;
            }

            if (isset($cards[$base]) && $base !== 'No time profile') {
                $cards[$base]++;
            }
            if ($late) {
                $cards['Late']++;
            }
            if ($noProfile || $base === 'No time profile') {
                $cards['No time profile']++;
            }

            $missingTime = $first === '' || $last === '';
            $isIncomplete = ! in_array($base, ['Present', 'Absent', 'On leave'], true)
                && ($missingTime || $base === 'Incomplete');

            $rows[] = [
                'id' => (string) $employment->id,
                'date' => $date,
                'employee_no' => (string) $employment->employee_no,
                'name' => (string) ($employment->person?->displayCallingName() ?? ''),
                'org_unit' => (string) ($assignment?->orgUnit?->name ?? ''),
                'shift' => (string) ($profile?->shift?->code ?? ''),
                'status' => $status,
                'base_status' => $base,
                'first_in' => $first,
                'last_out' => $last,
                'late_in' => $lateIn > 0 ? (string) $lateIn : '',
                'early_out' => $earlyOut > 0 ? (string) $earlyOut : '',
                'ot_morning' => $otMorning > 0 ? (string) $otMorning : '',
                'ot_evening' => $otEvening > 0 ? (string) $otEvening : '',
                'is_incomplete' => $isIncomplete,
                'month' => substr($date, 0, 7),
            ];
        }

        return ['rows' => $rows, 'cards' => $cards];
    }

    /**
     * @param  Collection<int, Employment>  $employments
     * @param  Collection<int|string, mixed>  $punchCounts
     * @param  Collection<int|string, Timecard>  $timecards
     * @return Collection<int|string, Timecard>
     */
    private function syncStaleTimecards(
        Collection $employments,
        string $date,
        Collection $punchCounts,
        Collection $timecards,
    ): Collection {
        $service = app(TimecardService::class);
        $dirty = false;

        foreach ($employments as $employment) {
            $counts = $punchCounts->get($employment->id);
            $punchCount = (int) ($counts->punch_count ?? 0);
            $card = $timecards->get($employment->id);

            if (! $this->cardNeedsRecompute($card, $counts, $punchCount)) {
                continue;
            }

            try {
                $service->compute($employment, $date);
                $dirty = true;
            } catch (TimecardLocked) {
                // Closed period — leave existing card as-is.
            }
        }

        if (! $dirty) {
            return $timecards;
        }

        return Timecard::query()
            ->whereIn('employment_id', $employments->pluck('id')->all())
            ->whereDate('work_date', $date)
            ->get()
            ->keyBy('employment_id');
    }

    private function cardNeedsRecompute(?Timecard $card, mixed $counts, int $punchCount): bool
    {
        if ($punchCount === 0) {
            return false;
        }

        if ($card === null) {
            return true;
        }

        if ((int) $card->punch_count !== $punchCount) {
            return true;
        }

        $tz = config('app.timezone');
        $firstAt = $counts->first_at ?? null;
        if ($firstAt !== null) {
            $cardFirst = $card->first_in?->timezone($tz)->format('Y-m-d H:i:s');
            $punchFirst = Carbon::parse($firstAt)->timezone($tz)->format('Y-m-d H:i:s');
            if ($cardFirst !== $punchFirst) {
                return true;
            }
        }

        if ($punchCount >= 2) {
            $lastAt = $counts->last_at ?? null;
            if ($lastAt !== null) {
                $cardLast = $card->last_out?->timezone($tz)->format('Y-m-d H:i:s');
                $punchLast = Carbon::parse($lastAt)->timezone($tz)->format('Y-m-d H:i:s');
                if ($cardLast !== $punchLast) {
                    return true;
                }
            }
        }

        return false;
    }

    private function pastStatus(?Timecard $card): string
    {
        if ($card === null) {
            return 'Absent';
        }

        return match ($card->exception) {
            TimecardException::MISSING_PUNCH => 'Incomplete',
            TimecardException::NO_PROFILE => 'No time profile',
            TimecardException::SHORT_PRESENCE => 'Incomplete',
            default => match ($card->day_type) {
                DayType::FULL => 'Present',
                DayType::HALF => 'Half',
                DayType::SHORT => 'Short',
                default => (int) $card->punch_count === 0 ? 'Absent' : 'None',
            },
        };
    }

    /** @return Collection<int, Employment> */
    private function employments(string $date): Collection
    {
        $unitIds = [];
        if ($this->orgUnitId !== '') {
            $unit = OrgUnit::query()->find((int) $this->orgUnitId);
            if ($unit !== null) {
                $unitIds = app(OrgUnitService::class)->descendantIds($unit);
            }
        }

        return Employment::query()
            ->with([
                'person',
                'assignments' => fn ($query) => $query->effectiveOn($date)->with('orgUnit'),
                'timeProfiles' => fn ($query) => $query->effectiveOn($date)->with('shift'),
            ])
            ->whereDate('hire_date', '<=', $date)
            ->where(function ($query) use ($date) {
                $query->whereNull('exit_date')->orWhereDate('exit_date', '>=', $date);
            })
            ->whereHas('assignments', function ($query) use ($date, $unitIds) {
                $query->whereDate('effective_from', '<=', $date)
                    ->where(function ($query) use ($date) {
                        $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
                    });
                if ($unitIds !== []) {
                    $query->whereIn('org_unit_id', $unitIds);
                }
            })
            ->when($this->shiftId !== '', function ($query) use ($date) {
                $query->whereHas('timeProfiles', function ($query) use ($date) {
                    $query->where('shift_id', (int) $this->shiftId)
                        ->whereDate('effective_from', '<=', $date)
                        ->where(function ($query) use ($date) {
                            $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
                        });
                });
            })
            ->orderBy('employee_no')
            ->get();
    }

    /** @param  list<int|string>  $employmentIds */
    private function voidLeaveWhenAttended(array $employmentIds, string $date): void
    {
        if ($employmentIds === []) {
            return;
        }

        $leaveService = app(LeaveService::class);
        $candidates = LeaveRequest::query()
            ->whereIn('employment_id', $employmentIds)
            ->whereDate('date', $date)
            ->whereIn('status', [LeaveStatus::PENDING, LeaveStatus::APPROVED])
            ->get(['employment_id']);

        $seen = [];
        foreach ($candidates as $leave) {
            $id = (int) $leave->employment_id;
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $leaveService->voidIfAttended($id, $date);
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function safeRange(): array
    {
        $today = now()->toDateString();
        $from = $this->parseDate($this->from) ?? $today;
        $to = $this->parseDate($this->to) ?? $today;
        $this->from = $from;
        $this->to = $to;

        if ($to < $from) {
            [$from, $to] = [$to, $from];
            $this->from = $from;
            $this->to = $to;
        }

        return [$from, $to];
    }

    private function parseDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    private function datesInRange(string $from, string $to): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();
        $dates = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    /** @return array<string, mixed> */
    private function absentReport(DailyAttendanceReportService $reports, string $from, string $to): array
    {
        if ($from === $to) {
            return $reports->build($from, $this->orgUnitId, $this->shiftId, $this->status);
        }

        return $this->mergeDayReports(
            fn (string $date) => $reports->build($date, $this->orgUnitId, $this->shiftId, $this->status),
            $from,
            $to,
            'absent_count',
            'absent_rate',
        );
    }

    /** @return array<string, mixed> */
    private function presentReport(DailyAttendanceReportService $reports, string $from, string $to): array
    {
        if ($from === $to) {
            return $reports->buildPresent($from, $this->orgUnitId, $this->shiftId, $this->status);
        }

        return $this->mergeDayReports(
            fn (string $date) => $reports->buildPresent($date, $this->orgUnitId, $this->shiftId, $this->status),
            $from,
            $to,
            'present_count',
            'present_rate',
        );
    }

    /** @return array<string, mixed> */
    private function incompleteReport(DailyAttendanceReportService $reports, string $from, string $to): array
    {
        if ($from === $to) {
            return $reports->buildIncomplete($from, $this->orgUnitId, $this->shiftId, $this->status);
        }

        return $this->mergeDayReports(
            fn (string $date) => $reports->buildIncomplete($date, $this->orgUnitId, $this->shiftId, $this->status),
            $from,
            $to,
            'incomplete_count',
            'incomplete_rate',
        );
    }

    /**
     * @param  callable(string): array<string, mixed>  $builder
     * @return array<string, mixed>
     */
    private function mergeDayReports(
        callable $builder,
        string $from,
        string $to,
        string $countKey,
        string $rateKey,
    ): array {
        $groups = [];
        $totalFull = 0;
        $totalPart = 0;
        $scopeLabel = 'Department (All)';

        foreach ($this->datesInRange($from, $to) as $date) {
            $day = $builder($date);
            $scopeLabel = (string) ($day['scope_label'] ?? $scopeLabel);
            $totalFull += (int) ($day['totals']['full_count'] ?? 0);
            $totalPart += (int) ($day['totals'][$countKey] ?? 0);

            foreach ($day['groups'] as $group) {
                $groups[] = [
                    ...$group,
                    'name' => $group['name'].' — '.$date,
                ];
            }
        }

        $rate = $totalFull === 0 ? '0.0' : number_format(($totalPart / $totalFull) * 100, 1, '.', '');

        return [
            'date' => $from.' to '.$to,
            'scope_label' => $scopeLabel,
            'groups' => $groups,
            'totals' => [
                'full_count' => $totalFull,
                $countKey => $totalPart,
                $rateKey => $rate,
            ],
        ];
    }

    private function reportFilename(string $prefix, string $from, string $to): string
    {
        return $from === $to
            ? $prefix.'-'.$from.'.pdf'
            : $prefix.'-'.$from.'-to-'.$to.'.pdf';
    }

    private function clock(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return Carbon::parse($value)->timezone(config('app.timezone'))->format('H:i');
    }

    /** @return list<int> */
    private function undecidedOtTimecardIds(string $date): array
    {
        $employmentIds = $this->employments($date)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($employmentIds === []) {
            return [];
        }

        return Timecard::query()
            ->whereDate('work_date', $date)
            ->whereIn('employment_id', $employmentIds)
            ->whereNull('ot_approved_minutes')
            ->whereNull('exception')
            ->whereRaw('(ot_morning_minutes + ot_evening_minutes) > 0')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
