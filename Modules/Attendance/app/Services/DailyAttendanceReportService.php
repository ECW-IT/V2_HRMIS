<?php

namespace Modules\Attendance\Services;

use App\Support\Reports\ReportEmploymentFilter;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Enums\SuperOtStatus;
use Modules\Attendance\Enums\TimecardException;
use Modules\Attendance\Exceptions\TimecardLocked;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Timecards\WorkDate;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Services\OrgUnitService;

final class DailyAttendanceReportService
{
    /** @var Collection<int|string, OrgUnit>|null */
    private ?Collection $orgUnitsById = null;

    public function __construct(
        private readonly OrgUnitService $orgUnits,
        private readonly TimecardService $timecards,
    ) {}

    /**
     * @return array{
     *     date: string,
     *     scope_label: string,
     *     groups: list<array{
     *         name: string,
     *         full_count: int,
     *         absent_count: int,
     *         absent_rate: string,
     *         employees: list<array{
     *             no: int,
     *             employee_no: string,
     *             name: string,
     *             absent_leave: string,
     *             remark: string
     *         }>
     *     }>,
     *     totals: array{full_count: int, absent_count: int, absent_rate: string}
     * }
     */
    public function build(string $date, string $orgUnitId = '', string $shiftId = '', string $status = '', string $callingName = '', string $departmentId = '', string $employeeNo = '', string|int|null $employmentId = null): array
    {
        $date = $this->safeDate($date);
        $scopeLabel = $this->scopeLabel($orgUnitId);
        $ctx = $this->dayContext($date, $orgUnitId, $shiftId, $callingName, $departmentId, $employeeNo, $employmentId);

        if ($ctx['employments']->isEmpty()) {
            return [
                'date' => $date,
                'scope_label' => $scopeLabel,
                'groups' => [],
                'totals' => [
                    'full_count' => 0,
                    'absent_count' => 0,
                    'absent_rate' => '0.0',
                ],
            ];
        }

        $this->voidLeaveForPunched($ctx['punchCounts'], $date);

        $leaveReasons = LeaveRequest::query()
            ->with('leaveType')
            ->whereIn('employment_id', $ctx['ids'])
            ->whereDate('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->get(['employment_id', 'leave_type_id', 'reason'])
            ->keyBy(fn (LeaveRequest $leave) => (int) $leave->employment_id);

        /** @var array<string, array{name: string, full_count: int, employees: list<array{employment_id: int, employee_no: string, name: string, base_status: string, remark: string}>}> $buckets */
        $buckets = [];

        foreach ($ctx['employments'] as $employment) {
            $employmentId = (int) $employment->id;
            $card = $ctx['timecards']->get($employment->id);
            $punchCount = (int) ($ctx['punchCounts']->get($employment->id)?->punch_count ?? 0);
            $leave = $leaveReasons->get($employmentId);

            if ($leave !== null && $punchCount === 0) {
                $base = $leave->leaveType?->countsAsPresent() ? 'Present' : 'On leave';
            } elseif ($ctx['isToday']) {
                $base = $punchCount >= 2 ? 'Present' : ($punchCount === 1 ? 'In' : 'Absent');
            } else {
                $base = $this->pastStatus($card);
            }

            if ($status !== '' && $status !== $base) {
                continue;
            }

            [$groupKey, $groupName] = $this->groupFor($employment, $date);

            if (! isset($buckets[$groupKey])) {
                $buckets[$groupKey] = [
                    'name' => $groupName,
                    'full_count' => 0,
                    'employees' => [],
                ];
            }

            $buckets[$groupKey]['full_count']++;

            // Report lists absent employees and all employees on approved leave.
            $isLeave = $leave !== null && $punchCount === 0;
            if ($base !== 'Absent' && $base !== 'On leave' && ! $isLeave) {
                continue;
            }

            $displayName = (string) ($employment->person?->displayCallingName() ?? '');

            $buckets[$groupKey]['employees'][] = [
                'employment_id' => $employmentId,
                'employee_no' => (string) $employment->employee_no,
                'name' => $displayName,
                'base_status' => $isLeave && $leave->leaveType?->name ? $leave->leaveType->name : $base,
                'remark' => $isLeave ? (string) ($leave->reason ?? '') : '',
            ];
        }

        uasort($buckets, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        $groups = [];
        $totalFull = 0;
        $totalAbsent = 0;
        $no = 1;

        foreach ($buckets as $bucket) {
            $fullCount = (int) $bucket['full_count'];
            // Absent count includes both Absent and On leave rows.
            $absentCount = count($bucket['employees']);

            $totalFull += $fullCount;
            $totalAbsent += $absentCount;

            if ($bucket['employees'] === []) {
                continue;
            }

            usort($bucket['employees'], fn (array $a, array $b): int => strcmp($a['employee_no'], $b['employee_no']));

            $employees = [];
            foreach ($bucket['employees'] as $employee) {
                $employees[] = [
                    'no' => $no++,
                    'employee_no' => $employee['employee_no'],
                    'name' => $employee['name'],
                    'absent_leave' => $employee['base_status'],
                    'remark' => $employee['remark'],
                ];
            }

            $groups[] = [
                'name' => $bucket['name'],
                'full_count' => $fullCount,
                'absent_count' => $absentCount,
                'absent_rate' => $this->rate($absentCount, $fullCount),
                'employees' => $employees,
            ];
        }

        return [
            'date' => $date,
            'scope_label' => $scopeLabel,
            'groups' => $groups,
            'totals' => [
                'full_count' => $totalFull,
                'absent_count' => $totalAbsent,
                'absent_rate' => $this->rate($totalAbsent, $totalFull),
            ],
        ];
    }

    /**
     * Present / In attendance report with first in and last out.
     *
     * @return array{
     *     date: string,
     *     scope_label: string,
     *     groups: list<array{
     *         name: string,
     *         full_count: int,
     *         present_count: int,
     *         present_rate: string,
     *         employees: list<array{
     *             no: int,
     *             employee_no: string,
     *             name: string,
     *             status: string,
     *             first_in: string,
     *             last_out: string
     *         }>
     *     }>,
     *     totals: array{full_count: int, present_count: int, present_rate: string}
     * }
     */
    public function buildPresent(string $date, string $orgUnitId = '', string $shiftId = '', string $status = '', string $callingName = '', string $departmentId = '', string $employeeNo = '', string|int|null $employmentId = null): array
    {
        $date = $this->safeDate($date);
        $scopeLabel = $this->scopeLabel($orgUnitId);
        $ctx = $this->dayContext($date, $orgUnitId, $shiftId, $callingName, $departmentId, $employeeNo, $employmentId);

        if ($ctx['employments']->isEmpty()) {
            return [
                'date' => $date,
                'scope_label' => $scopeLabel,
                'groups' => [],
                'totals' => [
                    'full_count' => 0,
                    'present_count' => 0,
                    'present_rate' => '0.0',
                ],
            ];
        }

        $this->voidLeaveForPunched($ctx['punchCounts'], $date);

        $leaves = LeaveRequest::query()
            ->with('leaveType')
            ->whereIn('employment_id', $ctx['ids'])
            ->whereDate('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->get(['employment_id', 'leave_type_id'])
            ->keyBy(fn (LeaveRequest $leave) => (int) $leave->employment_id);

        /** @var array<string, array{name: string, full_count: int, employees: list<array{employee_no: string, name: string, status: string, first_in: string, last_out: string}>}> $buckets */
        $buckets = [];

        foreach ($ctx['employments'] as $employment) {
            $employmentId = (int) $employment->id;
            $card = $ctx['timecards']->get($employment->id);
            $counts = $ctx['punchCounts']->get($employment->id);
            $punchCount = (int) ($counts->punch_count ?? 0);
            $leave = $leaves->get($employmentId);
            $base = $this->resolveBase($employmentId, $punchCount, $card, $leaves, $ctx['isToday']);

            if ($status !== '' && $status !== $base) {
                continue;
            }

            [$groupKey, $groupName] = $this->groupFor($employment, $date);

            if (! isset($buckets[$groupKey])) {
                $buckets[$groupKey] = [
                    'name' => $groupName,
                    'full_count' => 0,
                    'employees' => [],
                ];
            }

            $buckets[$groupKey]['full_count']++;

            if (! $this->isAttendedStatus($base)) {
                continue;
            }

            [$firstIn, $lastOut] = $this->inOutTimes($counts, $card, $punchCount, $ctx['isToday']);
            $statusLabel = ($leave !== null && $punchCount === 0 && $leave->leaveType?->countsAsPresent())
                ? $leave->leaveType->name
                : $base;

            $buckets[$groupKey]['employees'][] = [
                'employee_no' => (string) $employment->employee_no,
                'name' => (string) ($employment->person?->displayCallingName() ?? ''),
                'status' => $statusLabel,
                'first_in' => $firstIn,
                'last_out' => $lastOut,
            ];
        }

        uasort($buckets, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        $groups = [];
        $totalFull = 0;
        $totalPresent = 0;
        $no = 1;

        foreach ($buckets as $bucket) {
            $fullCount = (int) $bucket['full_count'];
            $presentCount = count($bucket['employees']);
            $totalFull += $fullCount;
            $totalPresent += $presentCount;

            if ($bucket['employees'] === []) {
                continue;
            }

            usort($bucket['employees'], fn (array $a, array $b): int => strcmp($a['employee_no'], $b['employee_no']));

            $employees = [];
            foreach ($bucket['employees'] as $employee) {
                $employees[] = [
                    'no' => $no++,
                    'employee_no' => $employee['employee_no'],
                    'name' => $employee['name'],
                    'status' => $employee['status'],
                    'first_in' => $employee['first_in'],
                    'last_out' => $employee['last_out'],
                ];
            }

            $groups[] = [
                'name' => $bucket['name'],
                'full_count' => $fullCount,
                'present_count' => $presentCount,
                'present_rate' => $this->rate($presentCount, $fullCount),
                'employees' => $employees,
            ];
        }

        return [
            'date' => $date,
            'scope_label' => $scopeLabel,
            'groups' => $groups,
            'totals' => [
                'full_count' => $totalFull,
                'present_count' => $totalPresent,
                'present_rate' => $this->rate($totalPresent, $totalFull),
            ],
        ];
    }

    /**
     * Incomplete attendance: missing first in or last out, or Incomplete (short presence); excludes Present / Absent / On leave.
     * Incomplete attendance: missing first in or last out, Incomplete (short presence), or Super OT incomplete.
     *
     * @return array{
     *     date: string,
     *     scope_label: string,
     *     groups: list<array{
     *         name: string,
     *         full_count: int,
     *         incomplete_count: int,
     *         incomplete_rate: string,
     *         employees: list<array{
     *             no: int,
     *             employment_id: int,
     *             employee_no: string,
     *             name: string,
     *             status: string,
     *             first_in: string,
     *             last_out: string
     *             last_out: string,
     *             super_ot_first: string,
     *             super_ot_last: string
     *         }>
     *     }>,
     *     totals: array{full_count: int, incomplete_count: int, incomplete_rate: string}
     * }
     */
    public function buildIncomplete(string $date, string $orgUnitId = '', string $shiftId = '', string $status = '', string $callingName = '', string $departmentId = '', string $employeeNo = '', string|int|null $employmentId = null): array
    {
        $date = $this->safeDate($date);
        $scopeLabel = $this->scopeLabel($orgUnitId);
        $ctx = $this->dayContext($date, $orgUnitId, $shiftId, $callingName, $departmentId, $employeeNo, $employmentId);
        $ctx['timecards'] = $this->refreshTimecards($ctx['employments'], $date, $ctx['punchCounts'], $ctx['timecards']);
        if ($ctx['employments']->isEmpty()) {
            return [
                'date' => $date,
                'scope_label' => $scopeLabel,
                'groups' => [],
                'totals' => [
                    'full_count' => 0,
                    'incomplete_count' => 0,
                    'incomplete_rate' => '0.0',
                ],
            ];
        }

        $this->voidLeaveForPunched($ctx['punchCounts'], $date);

        $leaves = LeaveRequest::query()
            ->with('leaveType')
            ->whereIn('employment_id', $ctx['ids'])
            ->whereDate('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->get(['employment_id', 'leave_type_id'])
            ->keyBy(fn (LeaveRequest $leave) => (int) $leave->employment_id);

        /** @var array<string, array{name: string, full_count: int, employees: list<array{employment_id: int, employee_no: string, name: string, status: string, first_in: string, last_out: string, super_ot_first: string, super_ot_last: string}>}> $buckets */
        $buckets = [];

        foreach ($ctx['employments'] as $employment) {
            $employmentId = (int) $employment->id;
            $card = $ctx['timecards']->get($employment->id);
            $counts = $ctx['punchCounts']->get($employment->id);
            $punchCount = (int) ($counts->punch_count ?? 0);
            $base = $this->resolveBase($employmentId, $punchCount, $card, $leaves, $ctx['isToday']);
            $superOtIncomplete = $card?->super_ot_status === SuperOtStatus::INCOMPLETE;

            if ($status !== '' && $status !== $base && ! ($superOtIncomplete && $status === 'Incomplete')) {
                continue;
            }

            [$groupKey, $groupName] = $this->groupFor($employment, $date);

            if (! isset($buckets[$groupKey])) {
                $buckets[$groupKey] = [
                    'name' => $groupName,
                    'full_count' => 0,
                    'employees' => [],
                ];
            }

            $buckets[$groupKey]['full_count']++;

            [$firstIn, $lastOut] = $this->inOutTimes($counts, $card, $punchCount, $ctx['isToday']);
            $missingTime = $firstIn === '' || $lastOut === '';
            $dayIncomplete = ! in_array($base, ['Present', 'Absent', 'On leave'], true)
                && ($missingTime || $base === 'Incomplete');

            if (! $dayIncomplete && ! $superOtIncomplete) {
                continue;
            }

            $buckets[$groupKey]['employees'][] = [
                'employment_id' => $employmentId,
                'employee_no' => (string) $employment->employee_no,
                'name' => (string) ($employment->person?->displayCallingName() ?? ''),
                'status' => $dayIncomplete ? $base : 'Super OT incomplete',
                'first_in' => $firstIn,
                'last_out' => $lastOut,
                'super_ot_first' => $this->clock($card?->super_ot_from),
                'super_ot_last' => $this->clock($card?->super_ot_to),
            ];
        }

        uasort($buckets, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        $groups = [];
        $totalFull = 0;
        $totalIncomplete = 0;
        $no = 1;

        foreach ($buckets as $bucket) {
            $fullCount = (int) $bucket['full_count'];
            $incompleteCount = count($bucket['employees']);
            $totalFull += $fullCount;
            $totalIncomplete += $incompleteCount;

            if ($bucket['employees'] === []) {
                continue;
            }

            usort($bucket['employees'], fn (array $a, array $b): int => strcmp($a['employee_no'], $b['employee_no']));

            $employees = [];
            foreach ($bucket['employees'] as $employee) {
                $employees[] = [
                    'no' => $no++,
                    'employment_id' => $employee['employment_id'],
                    'employee_no' => $employee['employee_no'],
                    'name' => $employee['name'],
                    'status' => $employee['status'],
                    'first_in' => $employee['first_in'],
                    'last_out' => $employee['last_out'],
                    'super_ot_first' => $employee['super_ot_first'],
                    'super_ot_last' => $employee['super_ot_last'],
                ];
            }

            $groups[] = [
                'name' => $bucket['name'],
                'full_count' => $fullCount,
                'incomplete_count' => $incompleteCount,
                'incomplete_rate' => $this->rate($incompleteCount, $fullCount),
                'employees' => $employees,
            ];
        }

        return [
            'date' => $date,
            'scope_label' => $scopeLabel,
            'groups' => $groups,
            'totals' => [
                'full_count' => $totalFull,
                'incomplete_count' => $totalIncomplete,
                'incomplete_rate' => $this->rate($totalIncomplete, $totalFull),
            ],
        ];
    }

    /**
     * Flat present rows for the hub (daily or range).
     *
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    public function tabularPresent(string $from, string $to, string $orgUnitId = '', string $shiftId = '', string $callingName = '', string $departmentId = '', string $employeeNo = '', string|int|null $employmentId = null): array
    {
        $headings = ['No.', 'Date', 'Section', 'Emp no', 'Name', 'Status', 'First in', 'Last out'];
        $rows = [];
        $no = 1;

        foreach ($this->datesInRange($from, $to) as $date) {
            $report = $this->buildPresent($date, $orgUnitId, $shiftId, '', $callingName, $departmentId, $employeeNo, $employmentId);
            foreach ($report['groups'] as $group) {
                foreach ($group['employees'] as $employee) {
                    $rows[] = [
                        (string) $no++,
                        $date,
                        $group['name'],
                        $employee['employee_no'],
                        $employee['name'],
                        $employee['status'],
                        $employee['first_in'] !== '' ? $employee['first_in'] : null,
                        $employee['last_out'] !== '' ? $employee['last_out'] : null,
                    ];
                }
            }
        }

        return [
            'title' => $this->rangeTitle('Present report', $from, $to),
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * Flat absent/on-leave rows for the hub (daily or range).
     *
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    public function tabularAbsent(string $from, string $to, string $orgUnitId = '', string $shiftId = '', string $callingName = '', string $departmentId = '', string $employeeNo = '', string|int|null $employmentId = null): array
    {
        $headings = ['No.', 'Date', 'Section', 'Emp no', 'Name', 'Absent / leave', 'Remark'];
        $rows = [];
        $no = 1;

        foreach ($this->datesInRange($from, $to) as $date) {
            $report = $this->build($date, $orgUnitId, $shiftId, '', $callingName, $departmentId, $employeeNo, $employmentId);
            foreach ($report['groups'] as $group) {
                foreach ($group['employees'] as $employee) {
                    $rows[] = [
                        (string) $no++,
                        $date,
                        $group['name'],
                        $employee['employee_no'],
                        $employee['name'],
                        $employee['absent_leave'],
                        $employee['remark'] !== '' ? $employee['remark'] : null,
                    ];
                }
            }
        }

        return [
            'title' => $this->rangeTitle('Absent report', $from, $to),
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * Flat invalid/incomplete rows for the hub (daily or range).
     *
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    public function tabularIncomplete(string $from, string $to, string $orgUnitId = '', string $shiftId = '', string $callingName = '', string $departmentId = '', string $employeeNo = '', string|int|null $employmentId = null): array
    {
        $headings = ['No.', 'Date', 'Section', 'Emp no', 'Name', 'Status', 'First in', 'Last out', 'Super OT first', 'Super OT last'];
        $rows = [];
        $no = 1;

        foreach ($this->datesInRange($from, $to) as $date) {
            $report = $this->buildIncomplete($date, $orgUnitId, $shiftId, '', $callingName, $departmentId, $employeeNo, $employmentId);
            foreach ($report['groups'] as $group) {
                foreach ($group['employees'] as $employee) {
                    $rows[] = [
                        (string) $no++,
                        $date,
                        $group['name'],
                        $employee['employee_no'],
                        $employee['name'],
                        $employee['status'],
                        $employee['first_in'] !== '' ? $employee['first_in'] : null,
                        $employee['last_out'] !== '' ? $employee['last_out'] : null,
                        ($employee['super_ot_first'] ?? '') !== '' ? $employee['super_ot_first'] : null,
                        ($employee['super_ot_last'] ?? '') !== '' ? $employee['super_ot_last'] : null,
                    ];
                }
            }
        }

        return [
            'title' => $this->rangeTitle('Incomplete report', $from, $to),
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{
     *     employments: Collection<int, Employment>,
     *     ids: list<int|string>,
     *     punchCounts: Collection<int|string, mixed>,
     *     timecards: Collection<int|string, Timecard>,
     *     isToday: bool
     * }
     */
    private function dayContext(string $date, string $orgUnitId, string $shiftId, string $callingName = '', string $departmentId = '', string $employeeNo = '', string|int|null $employmentId = null): array
    {
        $this->orgUnitsById = null;
        $employments = $this->employments($date, $orgUnitId, $shiftId, $callingName, $departmentId, $employeeNo, $employmentId);

        if ($employments->isEmpty()) {
            return [
                'employments' => $employments,
                'ids' => [],
                'punchCounts' => collect(),
                'timecards' => collect(),
                'isToday' => $date === Carbon::now(config('app.timezone'))->toDateString(),
            ];
        }

        $ids = $employments->pluck('id')->all();
        [$from, $to] = WorkDate::window($date);

        $punchCounts = Punch::query()
            ->whereIn('employment_id', $ids)
            ->where('resolution', PunchResolution::RESOLVED)
            ->where('punched_at', '>=', $from)
            ->where('punched_at', '<', $to)
            ->groupBy('employment_id')
            ->selectRaw('employment_id, COUNT(*) as punch_count, MIN(punched_at) as first_at, MAX(punched_at) as last_at')
            ->get()
            ->keyBy('employment_id');

        $timecards = Timecard::query()
            ->whereIn('employment_id', $ids)
            ->whereDate('work_date', $date)
            ->get()
            ->keyBy('employment_id');

        return [
            'employments' => $employments,
            'ids' => $ids,
            'punchCounts' => $punchCounts,
            'timecards' => $timecards,
            'isToday' => $date === Carbon::now(config('app.timezone'))->toDateString(),
        ];
    }

    /** @param  Collection<int|string, mixed>  $punchCounts */
    /**
     * @param  Collection<int, Employment>  $employments
     * @param  Collection<int|string, mixed>  $punchCounts
     * @param  Collection<int|string, Timecard>  $timecards
     * @return Collection<int|string, Timecard>
     */
    private function refreshTimecards(Collection $employments, string $date, Collection $punchCounts, Collection $timecards): Collection
    {
        $dirty = false;

        foreach ($employments as $employment) {
            $punchCount = (int) ($punchCounts->get($employment->id)->punch_count ?? 0);
            if ($punchCount === 0) {
                continue;
            }

            try {
                $this->timecards->compute($employment, $date);
                $dirty = true;
            } catch (TimecardLocked) {
                // Closed period — keep the stored card.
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

    private function voidLeaveForPunched(Collection $punchCounts, string $date): void
    {
        $punchedIds = $punchCounts
            ->filter(fn ($row) => (int) ($row->punch_count ?? 0) > 0)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($punchedIds === []) {
            return;
        }

        $leaveService = app(LeaveService::class);
        $seen = [];
        foreach (
            LeaveRequest::query()
                ->whereIn('employment_id', $punchedIds)
                ->whereDate('date', $date)
                ->whereIn('status', [LeaveStatus::PENDING, LeaveStatus::APPROVED])
                ->get(['employment_id']) as $candidate
        ) {
            $employmentId = (int) $candidate->employment_id;
            if (isset($seen[$employmentId])) {
                continue;
            }
            $seen[$employmentId] = true;
            $leaveService->voidIfAttended($employmentId, $date);
        }
    }

    /** @return array{0: string, 1: string} */
    private function groupFor(Employment $employment, string $date): array
    {
        $assignment = $employment->assignments->first()
            ?? $employment->assignmentOn($date);
        $section = $this->resolveSectionUnit($assignment?->orgUnit);
        $groupName = $section?->name ?? 'Unassigned';
        $groupKey = ($section?->id ?? 0).'|'.$groupName;

        return [$groupKey, $groupName];
    }

    /**
     * @param  Collection<int, LeaveRequest>  $leaves
     */
    private function resolveBase(int $employmentId, int $punchCount, ?Timecard $card, Collection $leaves, bool $isToday): string
    {
        $leave = $leaves->get($employmentId);
        if ($leave !== null && $punchCount === 0) {
            return $leave->leaveType?->countsAsPresent() ? 'Present' : 'On leave';
        }

        if ($isToday) {
            return $punchCount >= 2 ? 'Present' : ($punchCount === 1 ? 'In' : 'Absent');
        }

        return $this->pastStatus($card);
    }

    /** @return array{0: string, 1: string} */
    private function inOutTimes(mixed $counts, ?Timecard $card, int $punchCount, bool $isToday): array
    {
        if ($isToday) {
            return [
                $this->clock($counts->first_at ?? null),
                $punchCount >= 2 ? $this->clock($counts->last_at ?? null) : '',
            ];
        }

        $firstIn = $card?->first_in !== null
            ? $card->first_in->timezone(config('app.timezone'))->format('H:i')
            : $this->clock($counts->first_at ?? null);
        $lastOut = $card?->last_out !== null
            ? $card->last_out->timezone(config('app.timezone'))->format('H:i')
            : ($punchCount >= 2 ? $this->clock($counts->last_at ?? null) : '');

        return [$firstIn, $lastOut];
    }

    /**
     * @return list<string>
     */
    private function datesInRange(string $from, string $to): array
    {
        $start = Carbon::parse($this->safeDate($from))->startOfDay();
        $end = Carbon::parse($this->safeDate($to))->startOfDay();
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        $dates = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    private function rangeTitle(string $label, string $from, string $to): string
    {
        $from = $this->safeDate($from);
        $to = $this->safeDate($to);

        return $from === $to ? $label.' — '.$from : $label.' — '.$from.' to '.$to;
    }

    private function isAttendedStatus(string $base): bool
    {
        return in_array($base, ['In', 'Present', 'Half', 'Short', 'Incomplete'], true);
    }

    private function clock(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return Carbon::parse($value)->timezone(config('app.timezone'))->format('H:i');
    }

    private function scopeLabel(string $orgUnitId): string
    {
        if ($orgUnitId === '') {
            return 'Department (All)';
        }

        $unit = OrgUnit::query()->find((int) $orgUnitId);

        return $unit?->name ?? 'Department (All)';
    }

    private function rate(int $part, int $full): string
    {
        if ($full === 0) {
            return '0.0';
        }

        return number_format(($part / $full) * 100, 1, '.', '');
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

    /** @return Collection<int, Employment> */
    private function employments(string $date, string $orgUnitId, string $shiftId, string $callingName = '', string $departmentId = '', string $employeeNo = '', string|int|null $employmentId = null): Collection
    {
        $unitIds = [];
        if ($orgUnitId !== '') {
            $unit = OrgUnit::query()->find((int) $orgUnitId);
            if ($unit !== null) {
                $unitIds = $this->orgUnits->descendantIds($unit);
            }
        }

        $query = Employment::query()
            ->with([
                'person',
                'assignments' => fn ($query) => $query->effectiveOn($date)->with('orgUnit'),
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
            ->when($shiftId !== '', function ($query) use ($date, $shiftId) {
                $query->whereHas('timeProfiles', function ($query) use ($date, $shiftId) {
                    $query->where('shift_id', (int) $shiftId)
                        ->whereDate('effective_from', '<=', $date)
                        ->where(function ($query) use ($date) {
                            $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
                        });
                });
            });

        ReportEmploymentFilter::constrainEmployments($query, $callingName, $departmentId, $date, null, null, $employeeNo, $employmentId);

        return $query
            ->orderBy('employee_no')
            ->get();
    }

    private function resolveSectionUnit(?OrgUnit $unit): ?OrgUnit
    {
        if ($unit === null) {
            return null;
        }

        $index = $this->orgUnitsById();
        $current = $index->get($unit->id) ?? $unit;
        $fallback = $current;

        while ($current !== null) {
            if ($current->type === OrgUnitType::SECTION || $current->type === OrgUnitType::DEPARTMENT) {
                return $current;
            }
            $current = $current->parent_id
                ? $index->get($current->parent_id)
                : null;
        }

        return $fallback;
    }

    /** @return Collection<int|string, OrgUnit> */
    private function orgUnitsById(): Collection
    {
        return $this->orgUnitsById ??= OrgUnit::withoutGlobalScopes()
            ->get(['id', 'parent_id', 'name', 'type'])
            ->keyBy('id');
    }

    private function safeDate(string $date): string
    {
        try {
            return Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            return Carbon::now(config('app.timezone'))->toDateString();
        }
    }
}
