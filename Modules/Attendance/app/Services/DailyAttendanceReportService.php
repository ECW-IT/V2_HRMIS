<?php

namespace Modules\Attendance\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Attendance\Enums\DayType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Enums\TimecardException;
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
    public function __construct(
        private readonly TimeProfileService $profiles,
        private readonly OrgUnitService $orgUnits,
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
    public function build(string $date, string $orgUnitId = '', string $shiftId = '', string $status = ''): array
    {
        $date = $this->safeDate($date);
        $scopeLabel = $this->scopeLabel($orgUnitId);
        $employments = $this->employments($date, $orgUnitId, $shiftId);

        if ($employments->isEmpty()) {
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

        $ids = $employments->pluck('id')->all();
        [$from, $to] = WorkDate::window($date);
        $isToday = $date === Carbon::now(config('app.timezone'))->toDateString();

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

        $leaveService = app(LeaveService::class);
        $seen = [];
        foreach (
            LeaveRequest::query()
                ->whereIn('employment_id', $ids)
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

        $leaveReasons = LeaveRequest::query()
            ->whereIn('employment_id', $ids)
            ->whereDate('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->get(['employment_id', 'reason'])
            ->keyBy(fn (LeaveRequest $leave) => (int) $leave->employment_id);

        /** @var array<string, array{name: string, employees: list<array{employment_id: int, employee_no: string, name: string, base_status: string, remark: string}>}> $buckets */
        $buckets = [];

        foreach ($employments as $employment) {
            $employmentId = (int) $employment->id;
            $profile = $this->profiles->on($employment, $date);
            $card = $timecards->get($employment->id);
            $punchCount = (int) ($punchCounts->get($employment->id)?->punch_count ?? 0);
            $leave = $leaveReasons->get($employmentId);

            if ($leave !== null && $punchCount === 0) {
                $base = 'On leave';
            } elseif ($isToday) {
                $base = $punchCount >= 2 ? 'Present' : ($punchCount === 1 ? 'In' : 'Absent');
            } else {
                $base = $this->pastStatus($card);
            }

            if ($status !== '' && $status !== $base) {
                continue;
            }

            $assignment = $employment->assignmentOn($date);
            $section = $this->resolveSectionUnit($assignment?->orgUnit);
            $groupKey = ($section?->id ?? 0).'|'.($section?->name ?? 'Unassigned');
            $groupName = $section?->name ?? 'Unassigned';

            if (! isset($buckets[$groupKey])) {
                $buckets[$groupKey] = [
                    'name' => $groupName,
                    'full_count' => 0,
                    'employees' => [],
                ];
            }

            $buckets[$groupKey]['full_count']++;

            // Report lists only absent and leave — attended employees stay in the full count only.
            if ($base !== 'Absent' && $base !== 'On leave') {
                continue;
            }

            $calling = trim((string) ($employment->person?->calling_name ?? ''));
            $displayName = $calling !== ''
                ? $calling
                : (string) ($employment->person?->name_with_initials ?? '');

            $buckets[$groupKey]['employees'][] = [
                'employment_id' => $employmentId,
                'employee_no' => (string) $employment->employee_no,
                'name' => $displayName,
                'base_status' => $base,
                'remark' => $base === 'On leave' ? (string) ($leave?->reason ?? '') : '',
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
    public function buildPresent(string $date, string $orgUnitId = '', string $shiftId = '', string $status = ''): array
    {
        $date = $this->safeDate($date);
        $scopeLabel = $this->scopeLabel($orgUnitId);
        $employments = $this->employments($date, $orgUnitId, $shiftId);

        if ($employments->isEmpty()) {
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

        $ids = $employments->pluck('id')->all();
        [$from, $to] = WorkDate::window($date);
        $isToday = $date === Carbon::now(config('app.timezone'))->toDateString();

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

        $leaveService = app(LeaveService::class);
        $seen = [];
        foreach (
            LeaveRequest::query()
                ->whereIn('employment_id', $ids)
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

        $onLeaveIds = LeaveRequest::query()
            ->whereIn('employment_id', $ids)
            ->whereDate('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->pluck('employment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        /** @var array<string, array{name: string, full_count: int, employees: list<array{employee_no: string, name: string, status: string, first_in: string, last_out: string}>}> $buckets */
        $buckets = [];

        foreach ($employments as $employment) {
            $employmentId = (int) $employment->id;
            $card = $timecards->get($employment->id);
            $counts = $punchCounts->get($employment->id);
            $punchCount = (int) ($counts->punch_count ?? 0);

            if (in_array($employmentId, $onLeaveIds, true) && $punchCount === 0) {
                $base = 'On leave';
            } elseif ($isToday) {
                $base = $punchCount >= 2 ? 'Present' : ($punchCount === 1 ? 'In' : 'Absent');
            } else {
                $base = $this->pastStatus($card);
            }

            if ($status !== '' && $status !== $base) {
                continue;
            }

            $assignment = $employment->assignmentOn($date);
            $section = $this->resolveSectionUnit($assignment?->orgUnit);
            $groupKey = ($section?->id ?? 0).'|'.($section?->name ?? 'Unassigned');
            $groupName = $section?->name ?? 'Unassigned';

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

            $calling = trim((string) ($employment->person?->calling_name ?? ''));
            $displayName = $calling !== ''
                ? $calling
                : (string) ($employment->person?->name_with_initials ?? '');

            if ($isToday) {
                $firstIn = $this->clock($counts->first_at ?? null);
                $lastOut = $punchCount >= 2 ? $this->clock($counts->last_at ?? null) : '';
            } else {
                $firstIn = $card?->first_in !== null
                    ? $card->first_in->timezone(config('app.timezone'))->format('H:i')
                    : $this->clock($counts->first_at ?? null);
                $lastOut = $card?->last_out !== null
                    ? $card->last_out->timezone(config('app.timezone'))->format('H:i')
                    : ($punchCount >= 2 ? $this->clock($counts->last_at ?? null) : '');
            }

            $buckets[$groupKey]['employees'][] = [
                'employee_no' => (string) $employment->employee_no,
                'name' => $displayName,
                'status' => $base,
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
     * Incomplete attendance: missing first in or last out, or Too little presence; excludes Present / Absent / On leave.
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
     *             employee_no: string,
     *             name: string,
     *             status: string,
     *             first_in: string,
     *             last_out: string
     *         }>
     *     }>,
     *     totals: array{full_count: int, incomplete_count: int, incomplete_rate: string}
     * }
     */
    public function buildIncomplete(string $date, string $orgUnitId = '', string $shiftId = '', string $status = ''): array
    {
        $date = $this->safeDate($date);
        $scopeLabel = $this->scopeLabel($orgUnitId);
        $employments = $this->employments($date, $orgUnitId, $shiftId);

        if ($employments->isEmpty()) {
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

        $ids = $employments->pluck('id')->all();
        [$from, $to] = WorkDate::window($date);
        $isToday = $date === Carbon::now(config('app.timezone'))->toDateString();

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

        $leaveService = app(LeaveService::class);
        $seen = [];
        foreach (
            LeaveRequest::query()
                ->whereIn('employment_id', $ids)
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

        $onLeaveIds = LeaveRequest::query()
            ->whereIn('employment_id', $ids)
            ->whereDate('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->pluck('employment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        /** @var array<string, array{name: string, full_count: int, employees: list<array{employee_no: string, name: string, status: string, first_in: string, last_out: string}>}> $buckets */
        $buckets = [];

        foreach ($employments as $employment) {
            $employmentId = (int) $employment->id;
            $card = $timecards->get($employment->id);
            $counts = $punchCounts->get($employment->id);
            $punchCount = (int) ($counts->punch_count ?? 0);

            if (in_array($employmentId, $onLeaveIds, true) && $punchCount === 0) {
                $base = 'On leave';
            } elseif ($isToday) {
                $base = $punchCount >= 2 ? 'Present' : ($punchCount === 1 ? 'In' : 'Absent');
            } else {
                $base = $this->pastStatus($card);
            }

            if ($status !== '' && $status !== $base) {
                continue;
            }

            $assignment = $employment->assignmentOn($date);
            $section = $this->resolveSectionUnit($assignment?->orgUnit);
            $groupKey = ($section?->id ?? 0).'|'.($section?->name ?? 'Unassigned');
            $groupName = $section?->name ?? 'Unassigned';

            if (! isset($buckets[$groupKey])) {
                $buckets[$groupKey] = [
                    'name' => $groupName,
                    'full_count' => 0,
                    'employees' => [],
                ];
            }

            $buckets[$groupKey]['full_count']++;

            if (in_array($base, ['Present', 'Absent', 'On leave'], true)) {
                continue;
            }

            if ($isToday) {
                $firstIn = $this->clock($counts->first_at ?? null);
                $lastOut = $punchCount >= 2 ? $this->clock($counts->last_at ?? null) : '';
            } else {
                $firstIn = $card?->first_in !== null
                    ? $card->first_in->timezone(config('app.timezone'))->format('H:i')
                    : $this->clock($counts->first_at ?? null);
                $lastOut = $card?->last_out !== null
                    ? $card->last_out->timezone(config('app.timezone'))->format('H:i')
                    : ($punchCount >= 2 ? $this->clock($counts->last_at ?? null) : '');
            }

            $missingTime = $firstIn === '' || $lastOut === '';
            if (! $missingTime && $base !== 'Too little presence') {
                continue;
            }

            $calling = trim((string) ($employment->person?->calling_name ?? ''));
            $displayName = $calling !== ''
                ? $calling
                : (string) ($employment->person?->name_with_initials ?? '');

            $buckets[$groupKey]['employees'][] = [
                'employee_no' => (string) $employment->employee_no,
                'name' => $displayName,
                'status' => $base,
                'first_in' => $firstIn,
                'last_out' => $lastOut,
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
    public function tabularPresent(string $from, string $to, string $orgUnitId = '', string $shiftId = ''): array
    {
        $headings = ['No.', 'Date', 'Section', 'Emp no', 'Name', 'Status', 'First in', 'Last out'];
        $rows = [];
        $no = 1;

        foreach ($this->datesInRange($from, $to) as $date) {
            $report = $this->buildPresent($date, $orgUnitId, $shiftId);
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
    public function tabularAbsent(string $from, string $to, string $orgUnitId = '', string $shiftId = ''): array
    {
        $headings = ['No.', 'Date', 'Section', 'Emp no', 'Name', 'Absent / leave', 'Remark'];
        $rows = [];
        $no = 1;

        foreach ($this->datesInRange($from, $to) as $date) {
            $report = $this->build($date, $orgUnitId, $shiftId);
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
    public function tabularIncomplete(string $from, string $to, string $orgUnitId = '', string $shiftId = ''): array
    {
        $headings = ['No.', 'Date', 'Section', 'Emp no', 'Name', 'Status', 'First in', 'Last out'];
        $rows = [];
        $no = 1;

        foreach ($this->datesInRange($from, $to) as $date) {
            $report = $this->buildIncomplete($date, $orgUnitId, $shiftId);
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
            'title' => $this->rangeTitle('Invalid report', $from, $to),
            'headings' => $headings,
            'rows' => $rows,
        ];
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
        return in_array($base, ['In', 'Present', 'Half', 'Short', 'Missing punch', 'Too little presence'], true);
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
            TimecardException::MISSING_PUNCH => 'Missing punch',
            TimecardException::NO_PROFILE => 'No time profile',
            TimecardException::SHORT_PRESENCE => 'Too little presence',
            default => match ($card->day_type) {
                DayType::FULL => 'Present',
                DayType::HALF => 'Half',
                DayType::SHORT => 'Short',
                default => (int) $card->punch_count === 0 ? 'Absent' : 'None',
            },
        };
    }

    /** @return Collection<int, Employment> */
    private function employments(string $date, string $orgUnitId, string $shiftId): Collection
    {
        $unitIds = [];
        if ($orgUnitId !== '') {
            $unit = OrgUnit::query()->find((int) $orgUnitId);
            if ($unit !== null) {
                $unitIds = $this->orgUnits->descendantIds($unit);
            }
        }

        return Employment::query()
            ->with(['person'])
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
            })
            ->orderBy('employee_no')
            ->get();
    }

    private function resolveSectionUnit(?OrgUnit $unit): ?OrgUnit
    {
        $current = $unit;
        while ($current !== null) {
            if ($current->type === OrgUnitType::SECTION || $current->type === OrgUnitType::DEPARTMENT) {
                return $current;
            }
            $current = $current->parent_id
                ? OrgUnit::withoutGlobalScopes()->find($current->parent_id)
                : null;
        }

        return $unit;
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
