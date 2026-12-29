<?php

namespace Modules\CoreHr\Services;

use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Models\Timecard;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;

final class HomeDashboardService
{
    /**
     * @return array<string, array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>}|null>
     */
    public function summary(bool $includeAttendance = true): array
    {
        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $companyIds = $this->companyIds();
        $date = $today->toDateString();

        $attendance = $includeAttendance
            ? $this->attendanceToday($today, $companyIds)
            : [
                'today_present' => null,
                'today_leave' => null,
                'today_absent' => null,
                'today_late' => null,
            ];

        return [
            'total_employees' => $this->totalActive($companyIds, $date),
            ...$attendance,
            'today_birthdays' => $this->birthdaysOn($today, $companyIds),
            'tomorrow_birthdays' => $this->birthdaysOn($today->addDay(), $companyIds),
            'three_month' => $this->threeMonthCompleted($today, $companyIds),
            'six_month' => $this->sixMonthConfirmationDue($today, $companyIds),
        ];
    }

    /**
     * @param  list<int>  $companyIds
     * @return array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>}
     */
    private function totalActive(array $companyIds, string $date): array
    {
        $rows = Employment::query()
            ->whereIn('company_id', $companyIds)
            ->where('status', EmploymentStatus::ACTIVE)
            ->with([
                'person',
                'assignments' => fn ($q) => $q->effectiveOn($date)->with(['orgUnit.parent.parent']),
            ])
            ->orderBy('employee_no')
            ->get();

        return $this->peopleList($rows, $date);
    }

    /**
     * @param  list<int>  $companyIds
     * @return array{
     *     today_present: array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>},
     *     today_leave: array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>},
     *     today_absent: array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>},
     *     today_late: array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>},
     * }
     */
    private function attendanceToday(CarbonImmutable $today, array $companyIds): array
    {
        $date = $today->toDateString();
        $employments = $this->rosterEmployments($date, $companyIds);

        $present = collect();
        $absent = collect();
        $leave = collect();
        $late = collect();

        if ($employments->isEmpty()) {
            $empty = $this->peopleList(collect(), $date);

            return [
                'today_present' => $empty,
                'today_leave' => $empty,
                'today_absent' => $empty,
                'today_late' => $empty,
            ];
        }

        $ids = $employments->pluck('id')->all();
        $punchCounts = Punch::query()
            ->whereIn('employment_id', $ids)
            ->where('resolution', PunchResolution::RESOLVED)
            ->forWorkDay($date)
            ->groupBy('employment_id')
            ->selectRaw('employment_id, COUNT(*) as punch_count')
            ->get()
            ->keyBy('employment_id');

        $timecards = Timecard::query()
            ->whereIn('employment_id', $ids)
            ->whereDate('work_date', $date)
            ->get()
            ->keyBy('employment_id');

        $leavesByEmployment = LeaveRequest::query()
            ->with('leaveType')
            ->whereIn('employment_id', $ids)
            ->whereDate('date', $date)
            ->where('status', LeaveStatus::APPROVED)
            ->get()
            ->keyBy(fn (LeaveRequest $request) => (int) $request->employment_id);

        foreach ($employments as $employment) {
            $id = (int) $employment->id;
            $punchCount = (int) ($punchCounts->get($id)?->punch_count ?? 0);
            $card = $timecards->get($id);
            $leaveRequest = $leavesByEmployment->get($id);

            // Same rule as the daily board's "Today attendance" card.
            if ($punchCount > 0) {
                $present->push($employment);
            } elseif ($leaveRequest !== null) {
                if ($leaveRequest->leaveType?->countsAsPresent()) {
                    $present->push($employment);
                } else {
                    $leave->push($employment);
                }
            } else {
                $absent->push($employment);
            }

            if ($card !== null && ((int) $card->late_in_minutes + (int) $card->early_out_minutes) > 0) {
                $late->push($employment);
            }
        }

        return [
            'today_present' => $this->peopleList($present, $date),
            'today_leave' => $this->peopleList($leave, $date),
            'today_absent' => $this->peopleList($absent, $date),
            'today_late' => $this->peopleList($late, $date),
        ];
    }

    /**
     * @param  list<int>  $companyIds
     * @return array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>}
     */
    private function birthdaysOn(CarbonImmutable $day, array $companyIds): array
    {
        $date = $day->toDateString();

        $rows = Employment::query()
            ->whereIn('company_id', $companyIds)
            ->where('status', EmploymentStatus::ACTIVE)
            ->whereHas('person', function ($q) use ($day) {
                $q->whereMonth('date_of_birth', $day->month)
                    ->whereDay('date_of_birth', $day->day);
            })
            ->with([
                'person',
                'assignments' => fn ($q) => $q->effectiveOn($date)->with(['orgUnit.parent.parent']),
            ])
            ->orderBy('employee_no')
            ->get();

        return $this->peopleList($rows, $date);
    }

    /**
     * @param  list<int>  $companyIds
     * @return array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>}
     */
    private function threeMonthCompleted(CarbonImmutable $today, array $companyIds): array
    {
        $date = $today->toDateString();
        $start = $today->startOfMonth()->toDateString();
        $end = $today->endOfMonth()->toDateString();

        $rows = Employment::query()
            ->whereIn('company_id', $companyIds)
            ->where('status', EmploymentStatus::ACTIVE)
            ->whereRaw('DATE_ADD(hire_date, INTERVAL 3 MONTH) BETWEEN ? AND ?', [$start, $end])
            ->with([
                'person',
                'assignments' => fn ($q) => $q->effectiveOn($date)->with(['orgUnit.parent.parent']),
            ])
            ->orderBy('employee_no')
            ->get();

        return $this->peopleList($rows, $date);
    }

    /**
     * @param  list<int>  $companyIds
     * @return array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>}
     */
    private function sixMonthConfirmationDue(CarbonImmutable $today, array $companyIds): array
    {
        $date = $today->toDateString();
        $start = $today->startOfMonth()->toDateString();
        $end = $today->endOfMonth()->toDateString();

        $rows = Employment::query()
            ->whereIn('company_id', $companyIds)
            ->whereDate('confirmation_due_date', '>=', $start)
            ->whereDate('confirmation_due_date', '<=', $end)
            ->with([
                'person',
                'assignments' => fn ($q) => $q->effectiveOn($date)->with(['orgUnit.parent.parent']),
            ])
            ->orderBy('employee_no')
            ->get();

        return $this->peopleList($rows, $date);
    }

    /**
     * @param  list<int>  $companyIds
     * @return Collection<int, Employment>
     */
    private function rosterEmployments(string $date, array $companyIds): Collection
    {
        return Employment::query()
            ->whereIn('company_id', $companyIds)
            ->whereDate('hire_date', '<=', $date)
            ->where(function ($query) use ($date) {
                $query->whereNull('exit_date')->orWhereDate('exit_date', '>=', $date);
            })
            ->whereHas('assignments', function ($query) use ($date) {
                $query->whereDate('effective_from', '<=', $date)
                    ->where(function ($query) use ($date) {
                        $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
                    });
            })
            ->with([
                'person',
                'assignments' => fn ($q) => $q->effectiveOn($date)->with(['orgUnit.parent.parent']),
            ])
            ->orderBy('employee_no')
            ->get();
    }

    /**
     * @param  Collection<int, Employment>  $rows
     * @return array{count: int, people: list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>}
     */
    private function peopleList(Collection $rows, string $date): array
    {
        $people = $rows
            ->map(function (Employment $e) use ($date) {
                $assignment = $e->relationLoaded('assignments')
                    ? $e->assignments->first()
                    : $e->assignmentOn($date);
                $org = $this->orgUnitsByType($assignment?->orgUnit);

                return [
                    'employment_id' => (int) $e->id,
                    'person_id' => (int) ($e->person_id ?? $e->person?->id ?? 0),
                    'employee_no' => (string) $e->employee_no,
                    'name' => (string) ($e->person?->calling_name ?: $e->person?->name_with_initials ?? ''),
                    'department' => (string) ($org[OrgUnitType::DEPARTMENT->value] ?? ''),
                    'section' => (string) ($org[OrgUnitType::SECTION->value] ?? ''),
                    'subsection' => (string) ($org[OrgUnitType::SUBSECTION->value] ?? ''),
                    'photo_path' => $e->person?->photo_path ? (string) $e->person->photo_path : null,
                ];
            })
            ->values()
            ->all();

        return [
            'count' => $rows->count(),
            'people' => $people,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function orgUnitsByType(?OrgUnit $orgUnit): array
    {
        $map = [];
        $unit = $orgUnit;

        while ($unit !== null) {
            $type = $unit->type instanceof OrgUnitType ? $unit->type->value : (string) $unit->type;
            $map[$type] = $unit->name;
            $unit = $unit->parent;
        }

        return $map;
    }

    /** @return list<int> */
    private function companyIds(): array
    {
        $selected = CompanyContext::id();

        return $selected !== null ? [$selected] : CompanyContext::permittedIds();
    }
}
