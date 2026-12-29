<?php

namespace Modules\Attendance\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
use Modules\Attendance\Services\LateApprovalService;
use Modules\Attendance\Services\OtApprovalService;
use Modules\Attendance\Services\TimecardService;
use Modules\Attendance\Support\AttendanceNav;
use Modules\Attendance\Support\OtHours;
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

    public string $employeeNo = '';

    public string $shiftId = '';

    public string $status = '';

    public string $error = '';

    public string $notice = '';

    /** @var list<int|string> */
    public array $selected = [];

    public bool $showIncompleteModal = false;

    /** @var list<string> */
    public array $incompleteEmployeeNos = [];

    public bool $incompleteConfirmed = false;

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
        $this->selected = [];
        $this->closeIncompleteModal();
        $this->safeRange();
    }

    public function toggleAll(): void
    {
        $this->authorize('timecard.view');
        $this->authorizeApprove();
        $visibleKeys = $this->visibleRowKeys();
        $this->selected = $this->allVisibleSelected($visibleKeys) ? [] : $visibleKeys;
    }

    public function completeDate(DailyAttendanceReportService $reports, OtApprovalService $overtime, LateApprovalService $lateApproval): void
    {
        $this->authorize('timecard.view');
        $this->error = '';
        $this->notice = '';

        if ($this->selected !== []) {
            $this->authorizeApprove();
            if (! $this->incompleteConfirmed) {
                $incompleteNos = $this->incompleteEmployeeNos($this->build()['rows'], true);
                if ($incompleteNos !== []) {
                    $this->openIncompleteModal($incompleteNos);

                    return;
                }
            }

            $this->approveSelected($overtime, $lateApproval);
            $this->incompleteConfirmed = false;

            return;
        }

        $this->authorize('ot.approve');

        [$from, $to] = $this->safeRange();
        if ($from !== $to) {
            $this->error = 'Select a single date to complete.';

            return;
        }

        if (! $this->incompleteConfirmed) {
            $incompleteNos = $this->incompleteEmployeeNosFromReport($reports, $from, $to);
            if ($incompleteNos !== []) {
                $this->openIncompleteModal($incompleteNos);

                return;
            }
        }

        $this->incompleteConfirmed = false;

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

    public function confirmCompleteDate(DailyAttendanceReportService $reports, OtApprovalService $overtime, LateApprovalService $lateApproval): void
    {
        $this->authorize('timecard.view');
        $this->showIncompleteModal = false;
        $this->incompleteConfirmed = true;
        $this->completeDate($reports, $overtime, $lateApproval);
        $this->incompleteEmployeeNos = [];
    }

    public function cancelCompleteDate(): void
    {
        $this->authorize('timecard.view');
        $this->closeIncompleteModal();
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
        $canSelect = $this->canApprove();
        $visibleKeys = array_map(fn (array $row): string => $this->rowKey($row), $built['rows']);
        $canComplete = $canSelect && $this->selected !== [];
        $completeHint = ! $canSelect
            ? 'OT approval permission required.'
            : '';

        return view('attendance::livewire.daily-board', [
            'rows' => $built['rows'],
            'cards' => $built['cards'],
            'units' => OrgUnitOptions::forCompany(null),
            'employeeOptions' => Employment::query()
                ->with('person:id,calling_name,name_with_initials')
                ->when($this->orgUnitId !== '', function ($query) {
                    $unit = OrgUnit::query()->find((int) $this->orgUnitId);
                    if ($unit !== null) {
                        $unitIds = app(OrgUnitService::class)->descendantIds($unit);
                        $query->whereHas('assignments', function ($assignmentQuery) use ($unitIds) {
                            $assignmentQuery
                                ->effectiveOn($this->from)
                                ->whereIn('org_unit_id', $unitIds);
                        });
                    }
                })
                ->whereHas('assignments')
                ->orderBy('employee_no')
                ->get(['id', 'person_id', 'employee_no'])
                ->map(fn (Employment $employment) => [
                    'id' => (string) $employment->employee_no,
                    'label' => $employment->employee_no.' — '.($employment->person?->displayCallingName() ?? ''),
                ])
                ->all(),
            'shifts' => Shift::query()->where('is_active', true)->orderBy('code')->get(),
            'statuses' => ['In', 'Present', 'Absent', 'On leave', 'Incomplete', 'No time profile', 'Half', 'Short'],
            'canSelect' => $canSelect,
            'allSelected' => $this->allVisibleSelected($visibleKeys),
            'canComplete' => $canComplete,
            'completeHint' => $completeHint,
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
            'Today attendance' => 0,
            'Included employees' => 0,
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
            'Today attendance' => 0,
            'Included employees' => 0,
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
        $isToday = $date === Carbon::now(config('app.timezone'))->toDateString();

        $punchCounts = Punch::query()
            ->whereIn('employment_id', $ids)
            ->where('resolution', PunchResolution::RESOLVED)
            ->forWorkDay($date)
            ->groupBy('employment_id')
            ->selectRaw('employment_id, COUNT(*) as punch_count, MIN(punched_at) as first_at, MAX(punched_at) as last_at')
            ->get()
            ->keyBy('employment_id');

        $timecards = Timecard::query()
            ->whereIn('employment_id', $ids)
            ->where('work_date', $date)
            ->get()
            ->keyBy('employment_id');

        $timecards = $this->syncStaleTimecards($employments, $date, $punchCounts, $timecards);

        $punchedIds = $punchCounts
            ->filter(fn ($row) => (int) ($row->punch_count ?? 0) > 0)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->voidLeaveWhenAttended($punchedIds, $date);

        $leavesByEmployment = LeaveRequest::query()
            ->with('leaveType')
            ->whereIn('employment_id', $ids)
            ->where('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->get()
            ->keyBy(fn (LeaveRequest $leave) => (int) $leave->employment_id);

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
            $superOt = $card !== null ? (int) $card->super_ot_minutes : 0;
            $superOtFirst = $card?->super_ot_from?->timezone(config('app.timezone'))->format('H:i') ?? '';
            $superOtLast = $card?->super_ot_to?->timezone(config('app.timezone'))->format('H:i') ?? '';
            $late = ($lateIn + $earlyOut) > 0;

            $leave = $leavesByEmployment->get((int) $employment->id);
            $leaveTypeName = null;

            if ($leave !== null && $punchCount === 0) {
                $base = $leave->leaveType?->countsAsPresent() ? 'Present' : 'On leave';
                $leaveTypeName = $leave->leaveType?->name;
            } elseif ($isToday) {
                $base = $punchCount >= 2 ? 'Present' : ($punchCount === 1 ? 'In' : 'Absent');
            } else {
                $base = $this->pastStatus($card);
            }

            $companyId = (int) $employment->company_id;
            if (! array_key_exists($companyId, $holidayName)) {
                $holidayName[$companyId] = $holidays->on($companyId, $date)?->name;
            }

            $displayStatus = $leaveTypeName ?? $base;
            $status = $holidayName[$companyId] !== null
                ? $holidayName[$companyId].' · '.$displayStatus
                : $displayStatus;

            $assignment = $employment->assignments->first();
            $first = $isToday
                ? $this->clock($counts->first_at ?? null)
                : ($card?->first_in?->timezone(config('app.timezone'))->format('H:i') ?? '');
            $last = $isToday
                ? ($punchCount >= 2 ? $this->clock($counts->last_at ?? null) : '')
                : ($card?->last_out?->timezone(config('app.timezone'))->format('H:i') ?? '');

            $cards['Included employees']++;
            if ($this->attended($base, $punchCount)) {
                $cards['Today attendance']++;
            }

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
                'day_value' => $this->dayValueLabel($card),
                'first_in' => $first,
                'last_out' => $last,
                'super_ot_first' => $superOtFirst,
                'super_ot_last' => $superOtLast,
                'late_in' => $lateIn > 0 ? (string) $lateIn : '',
                'early_out' => $earlyOut > 0 ? (string) $earlyOut : '',
                'late_total' => ($lateIn + $earlyOut) > 0 ? (string) ($lateIn + $earlyOut) : '',
                'ot_morning' => OtHours::displayOrBlank($otMorning),
                'ot_evening' => OtHours::displayOrBlank($otEvening),
                'ot_total' => OtHours::displayOrBlank($otMorning + $otEvening),
                'super_ot' => OtHours::displayOrBlank($superOt),
                'is_incomplete' => $isIncomplete,
                'approval_state' => $this->approvalState($card),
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
        $computeIds = [];

        foreach ($employments as $employment) {
            $counts = $punchCounts->get($employment->id);
            if ((int) ($counts->punch_count ?? 0) > 0) {
                $computeIds[] = (int) $employment->id;
            }
        }

        if ($computeIds !== []) {
            $service->primeDay($date, $computeIds);
        }

        try {
            foreach ($employments as $employment) {
                $counts = $punchCounts->get($employment->id);
                $punchCount = (int) ($counts->punch_count ?? 0);

                if ($punchCount === 0) {
                    continue;
                }

                try {
                    $service->compute($employment, $date);
                    $dirty = true;
                } catch (TimecardLocked) {
                    // Closed period — leave existing card as-is.
                }
            }
        } finally {
            $service->clearPrime();
        }

        if (! $dirty) {
            return $timecards;
        }

        return Timecard::query()
            ->whereIn('employment_id', $employments->pluck('id')->all())
            ->where('work_date', $date)
            ->get()
            ->keyBy('employment_id');
    }

    private function approvalState(?Timecard $card): string
    {
        if ($card === null || $card->exception !== null) {
            return '';
        }

        $lateComputed = (int) $card->late_in_minutes + (int) $card->early_out_minutes;
        $otComputed = (int) $card->ot_morning_minutes + (int) $card->ot_evening_minutes;
        if ($lateComputed === 0 && $otComputed === 0) {
            return '';
        }

        $lateMatched = $lateComputed === 0
            || (bool) $card->late_waived
            || ($card->late_approved_minutes !== null && (int) $card->late_approved_minutes === $lateComputed);
        $otMatched = $otComputed === 0
            || ($card->ot_approved_minutes !== null && (int) $card->ot_approved_minutes === $otComputed);

        return $lateMatched && $otMatched ? 'approved' : 'pending';
    }

    private function attended(string $base, int $punchCount): bool
    {
        return $punchCount > 0
            || in_array($base, ['In', 'Present', 'Half', 'Short', 'Incomplete'], true);
    }

    private function pastStatus(?Timecard $card): string
    {
        if ($card === null) {
            return 'Absent';
        }

        return match ($card->exception) {
            TimecardException::MISSING_PUNCH,
            TimecardException::NO_PROFILE,
            TimecardException::SHORT_PRESENCE => $card->exception->label(),
            default => match ($card->day_type) {
                DayType::FULL => 'Present',
                DayType::HALF => 'Half',
                DayType::SHORT => 'Short',
                default => (int) $card->punch_count === 0 ? 'Absent' : 'None',
            },
        };
    }

    private function dayValueLabel(?Timecard $card): string
    {
        if ($card === null) {
            return '';
        }

        if ($card->exception !== null) {
            return $card->exception->label();
        }

        return match ($card->day_type) {
            DayType::FULL => 'Full',
            DayType::HALF => 'Half',
            DayType::SHORT => 'Short',
            default => 'None',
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
                'person:id,calling_name,name_with_initials',
                'assignments' => fn ($query) => $query->effectiveOn($date)->with('orgUnit:id,name'),
                'timeProfiles' => fn ($query) => $query->effectiveOn($date)->with('shift:id,code'),
            ])
            ->where('hire_date', '<=', $date)
            ->where(function ($query) use ($date) {
                $query->whereNull('exit_date')->orWhere('exit_date', '>=', $date);
            })
            ->whereHas('assignments', function ($query) use ($date, $unitIds) {
                $query->where('effective_from', '<=', $date)
                    ->where(function ($query) use ($date) {
                        $query->whereNull('effective_to')->orWhere('effective_to', '>=', $date);
                    });
                if ($unitIds !== []) {
                    $query->whereIn('org_unit_id', $unitIds);
                }
            })
            ->when($this->employeeNo !== '', fn ($query) => $query->where('employee_no', $this->employeeNo))
            ->when($this->shiftId !== '', function ($query) use ($date) {
                $query->whereHas('timeProfiles', function ($query) use ($date) {
                    $query->where('shift_id', (int) $this->shiftId)
                        ->where('effective_from', '<=', $date)
                        ->where(function ($query) use ($date) {
                            $query->whereNull('effective_to')->orWhere('effective_to', '>=', $date);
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
            ->where('date', $date)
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
            ->where('work_date', $date)
            ->whereIn('employment_id', $employmentIds)
            ->whereNull('ot_approved_minutes')
            ->whereNull('exception')
            ->whereRaw('(ot_morning_minutes + ot_evening_minutes) > 0')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function approveSelected(OtApprovalService $overtime, LateApprovalService $lateApproval): void
    {
        $this->authorizeApprove();

        $rows = [];
        foreach ($this->build()['rows'] as $row) {
            $rows[$this->rowKey($row)] = $row;
        }

        $chosen = [];
        foreach ($this->selected as $key) {
            $key = (string) $key;
            if (isset($rows[$key])) {
                $chosen[] = $rows[$key];
            }
        }

        if ($chosen === []) {
            $this->error = 'Select one or more rows.';

            return;
        }

        $incomplete = 0;
        $ready = [];
        foreach ($chosen as $row) {
            if (! empty($row['is_incomplete'])) {
                $incomplete++;

                continue;
            }
            $ready[] = $row;
        }
        if ($incomplete > 0 && ! $this->incompleteConfirmed) {
            $this->error = 'Fix '.$incomplete.' incomplete selected '
                .($incomplete === 1 ? 'row' : 'rows')
                .' before approval.';

            return;
        }
        $chosen = $ready;
        if ($chosen === []) {
            $this->notice = 'Nothing to approve on the selected rows.';
            $this->selected = [];

            return;
        }

        $user = $this->user();
        $otIds = [];
        $lateIds = [];

        foreach ($chosen as $row) {
            $card = Timecard::query()
                ->where('employment_id', (int) $row['id'])
                ->where('work_date', $row['date'])
                ->first();
            if ($card === null) {
                continue;
            }

            $computedOt = (int) $card->ot_morning_minutes + (int) $card->ot_evening_minutes;
            if ($user->can('ot.approve')
                && $card->exception === null
                && $computedOt > 0) {
                $otIds[] = (int) $card->id;
            }

            $computedLate = (int) $card->late_in_minutes + (int) $card->early_out_minutes;
            if ($user->can('late.waive')
                && ! $card->late_waived
                && $card->exception === null
                && $computedLate > 0) {
                $lateIds[] = (int) $card->id;
            }
        }

        if ($otIds === [] && $lateIds === []) {
            $this->notice = 'Nothing to approve on the selected rows.';
            $this->selected = [];

            return;
        }

        try {
            $otApproved = 0;
            $otSkipped = 0;
            $lateApproved = 0;
            $lateSkipped = 0;

            DB::transaction(function () use ($overtime, $lateApproval, $user, $otIds, $lateIds, &$otApproved, &$otSkipped, &$lateApproved, &$lateSkipped) {
                if ($otIds !== []) {
                    $result = $overtime->approveMany($otIds, $user);
                    $otApproved = (int) ($result['approved'] ?? 0);
                    $otSkipped = count($result['skipped'] ?? []);
                }

                if ($lateIds !== []) {
                    $result = $lateApproval->approveMany($lateIds, $user);
                    $lateApproved = (int) ($result['approved'] ?? 0);
                    $lateSkipped = count($result['skipped'] ?? []);
                }
            });
        } catch (DomainException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $parts = [];
        if ($user->can('ot.approve')) {
            $parts[] = 'OT approved '.$otApproved.($otSkipped > 0 ? '; skipped '.$otSkipped : '');
        }
        if ($user->can('late.waive')) {
            $parts[] = 'Late approved '.$lateApproved.($lateSkipped > 0 ? '; skipped '.$lateSkipped : '');
        }
        $this->notice = implode('. ', $parts).'.';
        $this->selected = [];
    }

    /** @return list<string> */
    private function visibleRowKeys(): array
    {
        return array_map(fn (array $row): string => $this->rowKey($row), $this->build()['rows']);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function incompleteEmployeeNos(array $rows, bool $selectedOnly): array
    {
        $selected = array_map('strval', $this->selected);
        $nos = [];
        foreach ($rows as $row) {
            if (empty($row['is_incomplete'])) {
                continue;
            }
            if ($selectedOnly && ! in_array($this->rowKey($row), $selected, true)) {
                continue;
            }
            $nos[] = (string) $row['employee_no'];
        }

        $nos = array_values(array_unique($nos));
        sort($nos);

        return $nos;
    }

    /** @return list<string> */
    private function incompleteEmployeeNosFromReport(DailyAttendanceReportService $reports, string $from, string $to): array
    {
        $report = $this->incompleteReport($reports, $from, $to);
        $nos = [];
        foreach ($report['groups'] as $group) {
            foreach ($group['employees'] as $employee) {
                $nos[] = (string) $employee['employee_no'];
            }
        }

        $nos = array_values(array_unique($nos));
        sort($nos);

        return $nos;
    }

    /** @param  list<string>  $employeeNos */
    private function openIncompleteModal(array $employeeNos): void
    {
        $this->incompleteEmployeeNos = $employeeNos;
        $this->showIncompleteModal = true;
        $this->incompleteConfirmed = false;
    }

    private function closeIncompleteModal(): void
    {
        $this->showIncompleteModal = false;
        $this->incompleteEmployeeNos = [];
        $this->incompleteConfirmed = false;
    }

    /** @param  array<string, mixed>  $row */
    private function rowKey(array $row): string
    {
        return $row['id'].'|'.$row['date'];
    }

    /** @param  list<string>  $visibleKeys */
    private function allVisibleSelected(array $visibleKeys): bool
    {
        return $visibleKeys !== [] && array_diff($visibleKeys, array_map('strval', $this->selected)) === [];
    }

    private function canApprove(): bool
    {
        $user = Auth::user();

        return $user?->can('ot.approve') === true || $user?->can('late.waive') === true;
    }

    private function authorizeApprove(): void
    {
        if (! $this->canApprove()) {
            $this->authorize('ot.approve');
        }
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
