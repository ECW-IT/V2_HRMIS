<?php

namespace Modules\Leave\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeaveApproverStatus;
use Modules\Leave\Exceptions\InvalidLeaveApprover;
use Modules\Leave\Models\LeaveApprover;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;

final class LeaveApproverService
{
    public function resolve(Employment $e, \DateTimeInterface|string $date): ?Employment
    {
        $day = Carbon::parse($date, config('app.timezone'))->toDateString();
        $assignment = $e->assignmentOn($day);
        $locationId = $assignment?->location_id !== null ? (int) $assignment->location_id : null;

        $employeeRow = $this->pickMatching(
            LeaveApprover::withoutGlobalScopes()
                ->where('company_id', $e->company_id)
                ->where('employment_id', $e->id)
                ->whereNull('org_unit_id')
                ->where('status', LeaveApproverStatus::ACTIVE)
                ->effectiveOn($day)
                ->with(['approverEmployment' => fn ($q) => $q->withoutGlobalScopes()->with('person')])
                ->get(),
            $locationId,
        );

        if ($employeeRow !== null) {
            return $employeeRow->approverEmployment;
        }

        $section = $this->resolveSectionUnit(
            $assignment?->org_unit_id
                ? OrgUnit::withoutGlobalScopes()->find($assignment->org_unit_id)
                : null
        );
        if ($section === null) {
            return null;
        }

        $sectionRow = $this->resolveSectionMapping(
            (int) $e->company_id,
            $section,
            $locationId,
            $day,
        );

        return $sectionRow?->approverEmployment;
    }

    /**
     * @param  array{
     *     company_id: int,
     *     employment_id?: int|null,
     *     org_unit_id?: int|null,
     *     approver_employment_id: int,
     *     location_id?: int|null,
     *     status?: LeaveApproverStatus|string,
     *     effective_from: \DateTimeInterface|string,
     * }  $data
     */
    public function create(array $data, User $by): LeaveApprover
    {
        $employmentId = $data['employment_id'] ?? null;
        $orgUnitId = $data['org_unit_id'] ?? null;
        $from = Carbon::parse($data['effective_from'], config('app.timezone'))->startOfDay();
        $status = $data['status'] ?? LeaveApproverStatus::ACTIVE;
        if (is_string($status)) {
            $status = LeaveApproverStatus::from($status);
        }

        if (($employmentId === null) === ($orgUnitId === null)) {
            throw new InvalidLeaveApprover('Set either an employee or a section, not both.');
        }

        $companyId = (int) $data['company_id'];
        $approverId = (int) $data['approver_employment_id'];
        $locationId = $data['location_id'] ?? null;

        $approver = Employment::query()->find($approverId);
        if ($approver === null || $approver->status !== EmploymentStatus::ACTIVE) {
            throw new InvalidLeaveApprover('The leave approved by employee is not active.');
        }
        if ((int) $approver->company_id !== $companyId) {
            throw new InvalidLeaveApprover('The leave approved by employee must be in the same company.');
        }

        if ($employmentId !== null) {
            $employment = Employment::query()->find((int) $employmentId);
            if ($employment === null || (int) $employment->company_id !== $companyId) {
                throw new InvalidLeaveApprover('The employee must be in the same company.');
            }
            if ((int) $employment->id === $approverId) {
                throw new InvalidLeaveApprover('The leave approved by employee cannot be the employee themself.');
            }
        }

        if ($orgUnitId !== null) {
            $unit = OrgUnit::query()->find((int) $orgUnitId);
            if ($unit === null || (int) $unit->company_id !== $companyId || ! $unit->is_active) {
                throw new InvalidLeaveApprover('The section is not valid for this company.');
            }
            if ($unit->type !== OrgUnitType::SECTION && $unit->type !== OrgUnitType::DEPARTMENT) {
                throw new InvalidLeaveApprover('The section must be a section or department.');
            }
        }

        if ($locationId !== null) {
            $location = Location::query()->find((int) $locationId);
            if ($location === null || ! $location->is_active) {
                throw new InvalidLeaveApprover('The branch is not active.');
            }
        }

        return DB::transaction(function () use ($companyId, $employmentId, $orgUnitId, $approverId, $locationId, $status, $from, $by) {
            if ($status === LeaveApproverStatus::ACTIVE) {
                $this->closeOpenRows($companyId, $employmentId, $orgUnitId, $locationId, $from->toDateString());
            }

            return LeaveApprover::query()->create([
                'company_id' => $companyId,
                'employment_id' => $employmentId,
                'org_unit_id' => $orgUnitId,
                'approver_employment_id' => $approverId,
                'location_id' => $locationId,
                'status' => $status,
                'effective_from' => $from->toDateString(),
                'effective_to' => null,
                'changed_by' => $by->id,
            ]);
        });
    }

    public function end(LeaveApprover $row, \DateTimeInterface|string $on, User $by): LeaveApprover
    {
        $day = Carbon::parse($on, config('app.timezone'))->startOfDay();
        if ($day->lt($row->effective_from)) {
            throw new InvalidLeaveApprover('The end date cannot be before the effective from date.');
        }

        $row->update([
            'effective_to' => $day->toDateString(),
            'status' => LeaveApproverStatus::INACTIVE,
            'changed_by' => $by->id,
        ]);

        return $row->fresh();
    }

    private function closeOpenRows(
        int $companyId,
        ?int $employmentId,
        ?int $orgUnitId,
        ?int $locationId,
        string $from,
    ): void {
        $query = LeaveApprover::query()
            ->where('company_id', $companyId)
            ->where('status', LeaveApproverStatus::ACTIVE)
            ->whereNull('effective_to')
            ->whereDate('effective_from', '<', $from);

        if ($employmentId !== null) {
            $query->where('employment_id', $employmentId)->whereNull('org_unit_id');
        } else {
            $query->whereNull('employment_id')->where('org_unit_id', $orgUnitId);
        }

        if ($locationId === null) {
            $query->whereNull('location_id');
        } else {
            $query->where('location_id', $locationId);
        }

        $closeTo = Carbon::parse($from, config('app.timezone'))->subDay()->toDateString();
        $query->update([
            'effective_to' => $closeTo,
            'status' => LeaveApproverStatus::INACTIVE,
        ]);
    }

    /** @param  Collection<int, LeaveApprover>  $rows */
    private function pickMatching($rows, ?int $locationId): ?LeaveApprover
    {
        if ($rows->isEmpty()) {
            return null;
        }

        if ($locationId !== null) {
            $specific = $rows->first(fn (LeaveApprover $row) => (int) $row->location_id === $locationId);
            if ($specific !== null) {
                return $specific;
            }
        }

        return $rows->first(fn (LeaveApprover $row) => $row->location_id === null);
    }

    private function resolveSectionMapping(
        int $companyId,
        OrgUnit $section,
        ?int $locationId,
        string $day,
    ): ?LeaveApprover {
        $exact = $this->pickMatching(
            $this->activeOrgUnitMappings($companyId, [$section->id], $day),
            $locationId,
        );
        if ($exact !== null) {
            return $exact;
        }

        if ($section->type === OrgUnitType::DEPARTMENT) {
            $childSectionIds = OrgUnit::withoutGlobalScopes()
                ->where('parent_id', $section->id)
                ->where('type', OrgUnitType::SECTION)
                ->where('is_active', true)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($childSectionIds === []) {
                return null;
            }

            $childMatches = collect($childSectionIds)
                ->map(fn (int $orgUnitId) => $this->pickMatching(
                    $this->activeOrgUnitMappings($companyId, [$orgUnitId], $day),
                    $locationId,
                ))
                ->filter()
                ->values();

            if ($childMatches->isEmpty()) {
                return null;
            }

            $uniqueApproverIds = $childMatches
                ->pluck('approver_employment_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            return $uniqueApproverIds->count() === 1 ? $childMatches->first() : null;
        }

        if ($section->type === OrgUnitType::SECTION && $section->parent_id !== null) {
            return $this->pickMatching(
                $this->activeOrgUnitMappings($companyId, [(int) $section->parent_id], $day),
                $locationId,
            );
        }

        return null;
    }

    /** @param  list<int>  $orgUnitIds */
    private function activeOrgUnitMappings(int $companyId, array $orgUnitIds, string $day): Collection
    {
        if ($orgUnitIds === []) {
            return collect();
        }

        return LeaveApprover::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereNull('employment_id')
            ->whereIn('org_unit_id', $orgUnitIds)
            ->where('status', LeaveApproverStatus::ACTIVE)
            ->effectiveOn($day)
            ->with(['approverEmployment' => fn ($q) => $q->withoutGlobalScopes()->with('person')])
            ->get();
    }

    private function resolveSectionUnit(?OrgUnit $unit): ?OrgUnit
    {
        $current = $unit;
        while ($current !== null) {
            if ($current->type === OrgUnitType::SECTION) {
                return $current;
            }
            if ($current->type === OrgUnitType::DEPARTMENT) {
                return $current;
            }
            $current = $current->parent_id ? OrgUnit::withoutGlobalScopes()->find($current->parent_id) : null;
        }

        return $unit;
    }
}
