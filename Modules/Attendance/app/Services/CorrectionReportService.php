<?php

namespace Modules\Attendance\Services;

use App\Support\Reports\ReportEmploymentFilter;
use Carbon\Carbon;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\SummaryOverride;
use Modules\Attendance\Models\TimecardDecisionLog;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Services\OrgUnitService;
use RuntimeException;

final class CorrectionReportService
{
    public function __construct(
        private readonly OrgUnitService $orgUnits,
    ) {}

    /**
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    public function run(string $from, string $to, string $orgUnitId = '', ?int $employmentId = null, string $callingName = '', string $departmentId = '', string $employeeNo = ''): array
    {
        [$from, $to] = $this->normalizeRange($from, $to);
        $unitIds = $this->unitIds($orgUnitId);
        $allowedIds = $this->employmentIds($from, $to, $unitIds, $employmentId, $callingName, $departmentId, $employeeNo);

        $rows = [];

        if ($allowedIds !== []) {
            $adjustments = AttendanceAdjustment::query()
                ->with(['employment.person', 'requestedBy', 'decidedBy'])
                ->whereIn('employment_id', $allowedIds)
                ->whereDate('work_date', '>=', $from)
                ->whereDate('work_date', '<=', $to)
                ->orderBy('work_date')
                ->get();

            foreach ($adjustments as $row) {
                $actor = $row->decidedBy?->name ?? $row->requestedBy?->name;
                $rows[] = [
                    $row->work_date->toDateString(),
                    $row->employment?->employee_no ?? '',
                    (string) ($row->employment?->person?->displayCallingName() ?? ''),
                    'Adjustment · '.$row->type->value,
                    trim(($row->status->value).($row->reason !== '' ? ' — '.$row->reason : '')),
                    $actor,
                    $row->decided_at?->timezone(config('app.timezone'))->format('Y-m-d H:i')
                        ?? $row->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                ];
            }

            $logs = TimecardDecisionLog::query()
                ->with(['employment.person', 'user'])
                ->whereIn('employment_id', $allowedIds)
                ->whereDate('work_date', '>=', $from)
                ->whereDate('work_date', '<=', $to)
                ->orderBy('work_date')
                ->get();

            foreach ($logs as $log) {
                $kind = is_string($log->kind) ? $log->kind : (string) $log->kind;
                $rows[] = [
                    $log->work_date->toDateString(),
                    $log->employment?->employee_no ?? '',
                    (string) ($log->employment?->person?->displayCallingName() ?? ''),
                    'Decision · '.$kind,
                    trim(($log->reason ?? '').' ('.$log->old_value.' → '.$log->new_value.')'),
                    $log->user?->name,
                    $log->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                ];
            }

            $overrides = SummaryOverride::query()
                ->with(['employment.person', 'setBy', 'payPeriod'])
                ->whereIn('employment_id', $allowedIds)
                ->whereHas('payPeriod', function ($query) use ($from, $to) {
                    $query->whereDate('start_date', '<=', $to)
                        ->whereDate('end_date', '>=', $from);
                })
                ->whereNull('cancelled_at')
                ->get();

            foreach ($overrides as $override) {
                $period = $override->payPeriod;
                $rows[] = [
                    $period?->start_date?->toDateString() ?? $from,
                    $override->employment?->employee_no ?? '',
                    (string) ($override->employment?->person?->displayCallingName() ?? ''),
                    'Override · '.$override->field->value,
                    trim($override->reason.' (value '.$override->value.')'),
                    $override->setBy?->name,
                    $period?->start_date?->toDateString().'–'.$period?->end_date?->toDateString(),
                ];
            }
        }

        usort($rows, function (array $a, array $b): int {
            return strcmp((string) $a[0], (string) $b[0])
                ?: strcmp((string) $a[1], (string) $b[1]);
        });

        return [
            'title' => $from === $to
                ? 'Correction report — '.$from
                : 'Correction report — '.$from.' to '.$to,
            'headings' => ['Date', 'Emp no', 'Name', 'Kind', 'Detail', 'Actor', 'Recorded'],
            'rows' => $rows,
        ];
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

    /** @return list<int> */
    private function unitIds(string $orgUnitId): array
    {
        if ($orgUnitId === '') {
            return [];
        }

        $unit = OrgUnit::query()->find((int) $orgUnitId);

        return $unit === null ? [] : $this->orgUnits->descendantIds($unit);
    }

    /**
     * @param  list<int>  $unitIds
     * @return list<int>
     */
    private function employmentIds(string $from, string $to, array $unitIds, ?int $employmentId, string $callingName = '', string $departmentId = '', string $employeeNo = ''): array
    {
        $query = Employment::query()
            ->whereDate('hire_date', '<=', $to)
            ->where(function ($query) use ($from) {
                $query->whereNull('exit_date')->orWhereDate('exit_date', '>=', $from);
            })
            ->when($employmentId !== null, fn ($query) => $query->whereKey($employmentId))
            ->when($unitIds !== [], function ($query) use ($from, $to, $unitIds) {
                $query->whereHas('assignments', function ($query) use ($from, $to, $unitIds) {
                    $query->whereDate('effective_from', '<=', $to)
                        ->where(function ($query) use ($from) {
                            $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from);
                        })
                        ->whereIn('org_unit_id', $unitIds);
                });
            });

        ReportEmploymentFilter::constrainEmployments($query, $callingName, $departmentId, $from, $from, $to, $employeeNo);

        return $query
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
