<?php

namespace Modules\Leave\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Calendar\Services\HolidayService;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Assignment;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Services\OrgUnitService;

final class LeaveRosterService
{
    /**
     * @return array{
     *     month: string,
     *     month_label: string,
     *     days_in_month: int,
     *     holidays: array<int, string>,
     *     groups: list<array{
     *         org_unit_id: int|null,
     *         name: string,
     *         employees: list<array{
     *             employment_id: int,
     *             employee_no: string,
     *             name: string,
     *             days: array<int, list<string>>,
     *             leave_count: float
     *         }>
     *     }>
     * }
     */
    public function build(string $month, ?int $companyId, ?int $orgUnitId = null, ?int $employmentId = null): array
    {
        $start = Carbon::createFromFormat('Y-m', $month, config('app.timezone'))->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = (int) $start->daysInMonth;
        $asOf = $start->toDateString();
        $holidaysByDay = $this->holidaysByDay($companyId, $start, $end);

        $scopedUnitIds = null;
        if ($orgUnitId !== null) {
            $unit = OrgUnit::withoutGlobalScopes()->find($orgUnitId);
            $scopedUnitIds = $unit !== null
                ? app(OrgUnitService::class)->descendantIds($unit)
                : [];
        }

        $leaveQuery = LeaveRequest::withoutGlobalScopes()
            ->with(['employment.person'])
            ->where('status', LeaveStatus::APPROVED)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString());

        if ($companyId !== null) {
            $leaveQuery->where('company_id', $companyId);
        }
        if ($employmentId !== null) {
            $leaveQuery->where('employment_id', $employmentId);
        }

        $leaves = $leaveQuery->get();
        $leaveService = app(LeaveService::class);
        $voided = [];
        foreach ($leaves as $leave) {
            $key = $leave->employment_id.'|'.$leave->date->toDateString();
            if (isset($voided[$key])) {
                continue;
            }
            $voided[$key] = true;
            $leaveService->voidIfAttended((int) $leave->employment_id, $leave->date->toDateString());
        }
        $leaves = $leaveQuery->get();

        /** @var array<int, array{employment: Employment, days: array<int, list<string>>, leave_count: float, org_unit_id: int|null, group_name: string}> $byEmployment */
        $byEmployment = [];

        foreach ($leaves as $leave) {
            $employment = $leave->employment;
            if ($employment === null) {
                continue;
            }

            $assignment = $employment->assignmentOn($leave->date->toDateString())
                ?? $employment->assignmentOn($asOf);
            $resolved = $this->resolveSectionUnit(
                $assignment?->org_unit_id
                    ? OrgUnit::withoutGlobalScopes()->find($assignment->org_unit_id)
                    : null
            );

            if ($scopedUnitIds !== null) {
                $assignmentUnitId = $assignment?->org_unit_id !== null ? (int) $assignment->org_unit_id : null;
                $groupId = $resolved?->id !== null ? (int) $resolved->id : null;
                $inScope = ($assignmentUnitId !== null && in_array($assignmentUnitId, $scopedUnitIds, true))
                    || ($groupId !== null && in_array($groupId, $scopedUnitIds, true));
                if (! $inScope) {
                    continue;
                }
            }

            $id = (int) $employment->id;
            if (! isset($byEmployment[$id])) {
                $byEmployment[$id] = [
                    'employment' => $employment,
                    'days' => [],
                    'leave_count' => 0.0,
                    'org_unit_id' => $resolved?->id !== null ? (int) $resolved->id : null,
                    'group_name' => $resolved?->name ?? 'Unassigned',
                ];
            }

            $dayNum = (int) $leave->date->day;
            $code = $this->portionCode($leave->portion);
            $byEmployment[$id]['days'][$dayNum] ??= [];
            if (! in_array($code, $byEmployment[$id]['days'][$dayNum], true)) {
                $byEmployment[$id]['days'][$dayNum][] = $code;
            }
            $byEmployment[$id]['leave_count'] += (float) $leave->days;
        }

        $activeQuery = Employment::withoutGlobalScopes()
            ->with('person')
            ->where('status', EmploymentStatus::ACTIVE)
            ->where('hrmis_active', true);

        if ($companyId !== null) {
            $activeQuery->where('company_id', $companyId);
        }
        if ($employmentId !== null) {
            $activeQuery->whereKey($employmentId);
        }

        $activeIds = $activeQuery->pluck('id')->map(fn ($id) => (int) $id)->all();
        $assignments = Assignment::query()
            ->whereIn('employment_id', $activeIds === [] ? [0] : $activeIds)
            ->effectiveOn($asOf)
            ->get()
            ->keyBy('employment_id');

        $employments = Employment::withoutGlobalScopes()
            ->with('person')
            ->whereIn('id', $activeIds === [] ? [0] : $activeIds)
            ->get()
            ->keyBy('id');

        foreach ($employments as $employment) {
            $id = (int) $employment->id;
            $assignment = $assignments->get($id);
            $resolved = $this->resolveSectionUnit(
                $assignment?->org_unit_id
                    ? OrgUnit::withoutGlobalScopes()->find($assignment->org_unit_id)
                    : null
            );

            if ($scopedUnitIds !== null) {
                $assignmentUnitId = $assignment?->org_unit_id !== null ? (int) $assignment->org_unit_id : null;
                $groupId = $resolved?->id !== null ? (int) $resolved->id : null;
                $inScope = ($assignmentUnitId !== null && in_array($assignmentUnitId, $scopedUnitIds, true))
                    || ($groupId !== null && in_array($groupId, $scopedUnitIds, true));
                if (! $inScope) {
                    continue;
                }
            }

            if (! isset($byEmployment[$id])) {
                $byEmployment[$id] = [
                    'employment' => $employment,
                    'days' => [],
                    'leave_count' => 0.0,
                    'org_unit_id' => $resolved?->id !== null ? (int) $resolved->id : null,
                    'group_name' => $resolved?->name ?? 'Unassigned',
                ];
            } elseif ($byEmployment[$id]['org_unit_id'] === null && $resolved !== null) {
                $byEmployment[$id]['org_unit_id'] = (int) $resolved->id;
                $byEmployment[$id]['group_name'] = $resolved->name;
            }
        }

        /** @var Collection<string, Collection<int, array<string, mixed>>> $grouped */
        $grouped = collect($byEmployment)
            ->groupBy(fn (array $row) => $row['group_name'].'|'.($row['org_unit_id'] ?? '0'))
            ->sortKeys();

        $groups = [];
        foreach ($grouped as $key => $rows) {
            [$name] = explode('|', (string) $key, 2);
            $employees = $rows
                ->sortBy(fn (array $row) => $row['employment']->employee_no)
                ->values()
                ->map(function (array $row) {
                    ksort($row['days']);

                    return [
                        'employment_id' => (int) $row['employment']->id,
                        'employee_no' => (string) $row['employment']->employee_no,
                        'name' => (string) ($row['employment']->person?->name_with_initials ?? ''),
                        'days' => $row['days'],
                        'leave_count' => round($row['leave_count'], 2),
                    ];
                })
                ->all();

            if ($employees === []) {
                continue;
            }

            $groups[] = [
                'org_unit_id' => $rows->first()['org_unit_id'] ?? null,
                'name' => $name,
                'employees' => $employees,
            ];
        }

        usort($groups, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return [
            'month' => $month,
            'month_label' => $start->format('F Y'),
            'days_in_month' => $daysInMonth,
            'holidays' => $holidaysByDay,
            'groups' => $groups,
        ];
    }

    public function portionCode(LeavePortion $portion): string
    {
        return match ($portion) {
            LeavePortion::FULL => 'F/D',
            LeavePortion::MORNING, LeavePortion::EVENING => 'H/D',
        };
    }

    /** @return array<int, string> day number => holiday name */
    private function holidaysByDay(?int $companyId, Carbon $start, Carbon $end): array
    {
        if ($companyId === null) {
            return [];
        }

        $keyed = app(HolidayService::class)->between(
            $companyId,
            $start->toDateString(),
            $end->toDateString(),
        );

        $byDay = [];
        foreach ($keyed as $date => $holiday) {
            $byDay[(int) Carbon::parse($date)->day] = (string) $holiday->name;
        }

        return $byDay;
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
}
