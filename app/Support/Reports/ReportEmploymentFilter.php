<?php

namespace App\Support\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Services\OrgUnitService;

final class ReportEmploymentFilter
{
    public static function likePrefix(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }

    public static function likeContains(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }

    /** @return list<int> */
    public static function departmentUnitIds(string|int|null $departmentId): array
    {
        $id = (int) $departmentId;
        if ($id < 1) {
            return [];
        }

        $unit = OrgUnit::query()->find($id);
        if ($unit === null) {
            return [0];
        }

        return app(OrgUnitService::class)->descendantIds($unit);
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    public static function employeeOptions(?int $companyId, string|int|null $departmentId = null, bool $useCallingName = false): array
    {
        if ($companyId === null) {
            return [];
        }

        $asOf = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $query = Employment::query()
            ->where('company_id', $companyId)
            ->with('person')
            ->orderBy('employee_no');

        self::constrainEmployments($query, '', $departmentId, $asOf);

        return $query
            ->get()
            ->map(function (Employment $employment) use ($useCallingName) {
                if ($useCallingName) {
                    $name = trim((string) ($employment->person?->displayCallingName() ?? ''));

                    return [
                        'id' => (int) $employment->id,
                        'label' => $employment->employee_no.' — '.$name,
                    ];
                }

                $name = trim((string) ($employment->person?->name_with_initials ?? ''));
                $calling = trim((string) ($employment->person?->calling_name ?? ''));
                $label = $employment->employee_no.' — '.$name;
                if ($calling !== '' && strcasecmp($calling, $name) !== 0) {
                    $label .= ' ('.$calling.')';
                }

                return [
                    'id' => (int) $employment->id,
                    'label' => $label,
                ];
            })
            ->values()
            ->all();
    }

    /** @return list<string> */
    public static function employeeNos(?int $companyId, string|int|null $departmentId = null): array
    {
        if ($companyId === null) {
            return [];
        }

        $asOf = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $query = Employment::query()
            ->where('company_id', $companyId)
            ->orderBy('employee_no');

        self::constrainEmployments($query, '', $departmentId, $asOf);

        return $query
            ->pluck('employee_no')
            ->map(fn ($no) => (string) $no)
            ->values()
            ->all();
    }

    /** @param  list<string>  $employeeNos */
    public static function employeeNoFits(string $employeeNo, array $employeeNos): bool
    {
        $term = trim($employeeNo);
        if ($term === '') {
            return true;
        }

        foreach ($employeeNos as $no) {
            if (stripos($no, $term) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Builder<Employment>  $query
     */
    public static function constrainEmployments(
        Builder $query,
        string $callingName,
        string|int|null $departmentId,
        string $asOf,
        ?string $from = null,
        ?string $to = null,
        string $employeeNo = '',
        string|int|null $employmentId = null,
    ): void {
        $employmentId = (int) $employmentId;
        if ($employmentId > 0) {
            $query->whereKey($employmentId);
        }

        $employeeNo = trim($employeeNo);
        if ($employeeNo !== '') {
            $query->where('employee_no', 'like', self::likeContains($employeeNo));
        }

        $callingName = trim($callingName);
        if ($callingName !== '') {
            $query->whereHas(
                'person',
                fn ($person) => $person->where('calling_name', 'like', self::likePrefix($callingName)),
            );
        }

        $unitIds = self::departmentUnitIds($departmentId);
        if ($unitIds === []) {
            return;
        }

        $rangeFrom = $from ?? $asOf;
        $rangeTo = $to ?? $asOf;

        $query->whereHas('assignments', function ($assignment) use ($unitIds, $rangeFrom, $rangeTo): void {
            $assignment->whereDate('effective_from', '<=', $rangeTo)
                ->where(function ($inner) use ($rangeFrom): void {
                    $inner->whereNull('effective_to')->orWhereDate('effective_to', '>=', $rangeFrom);
                })
                ->whereIn('org_unit_id', $unitIds);
        });
    }

    /**
     * @param  Builder<\Modules\Payroll\Models\PayRunEmployee>|\Illuminate\Database\Eloquent\Relations\Relation<\Modules\Payroll\Models\PayRunEmployee, *, *>  $query
     */
    public static function constrainPayRunEmployees(
        $query,
        string $callingName,
        string|int|null $departmentId,
        string $employeeNo = '',
        string|int|null $employmentId = null,
    ): void {
        $employmentId = (int) $employmentId;
        if ($employmentId > 0) {
            $query->where('employment_id', $employmentId);
        }

        $employeeNo = trim($employeeNo);
        if ($employeeNo !== '') {
            $query->where('employee_no', 'like', self::likeContains($employeeNo));
        }

        $callingName = trim($callingName);
        if ($callingName !== '') {
            $query->whereHas(
                'employment.person',
                fn ($person) => $person->where('calling_name', 'like', self::likePrefix($callingName)),
            );
        }

        $unitIds = self::departmentUnitIds($departmentId);
        if ($unitIds !== []) {
            $query->whereIn('org_unit_id', $unitIds);
        }
    }

    public static function employmentMatches(
        Employment $employment,
        string $asOf,
        string $callingName,
        string|int|null $departmentId,
        ?string $from = null,
        ?string $to = null,
        string $employeeNo = '',
        string|int|null $employmentId = null,
    ): bool {
        $query = Employment::query()->whereKey($employment->id);
        self::constrainEmployments($query, $callingName, $departmentId, $asOf, $from, $to, $employeeNo, $employmentId);

        return $query->exists();
    }
}
