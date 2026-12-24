<?php

namespace Modules\Attendance\Services;

use App\Support\Reports\ReportEmploymentFilter;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Attendance\Models\Timecard;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Services\OrgUnitService;
use RuntimeException;

final class OtReportService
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
        $employmentIds = $this->employmentIds($from, $to, $unitIds, $employmentId, $callingName, $departmentId, $employeeNo);
        if ($employmentIds === []) {
            return [
                'title' => $this->title($from, $to),
                'headings' => $this->headings(),
                'rows' => [],
            ];
        }

        $cards = Timecard::query()
            ->with(['employment.person'])
            ->whereIn('employment_id', $employmentIds)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->where(function ($query) {
                $query->where('ot_morning_minutes', '>', 0)
                    ->orWhere('ot_evening_minutes', '>', 0)
                    ->orWhere('ot_approved_minutes', '>', 0);
            })
            ->orderBy('work_date')
            ->orderBy('employment_id')
            ->get();

        $rows = [];
        foreach ($cards as $card) {
            $morning = (int) $card->ot_morning_minutes;
            $evening = (int) $card->ot_evening_minutes;
            $total = $morning + $evening;
            $approved = $card->ot_approved_minutes;
            $status = $approved === null
                ? 'Undecided'
                : ((int) $approved > 0 ? 'Approved' : 'Cleared');

            $assignment = $card->employment?->assignmentOn($card->work_date->toDateString());
            $rows[] = [
                $card->employment?->employee_no ?? '',
                (string) ($card->employment?->person?->displayCallingName() ?? ''),
                (string) ($assignment?->orgUnit?->name ?? ''),
                $card->work_date->toDateString(),
                $this->hours($morning),
                $this->hours($evening),
                $this->hours($total),
                $approved === null ? null : $this->hours((int) $approved),
                $status,
            ];
        }

        return [
            'title' => $this->title($from, $to),
            'headings' => $this->headings(),
            'rows' => $rows,
        ];
    }

    /** @return list<string> */
    private function headings(): array
    {
        return ['Emp no', 'Name', 'Org unit', 'Date', 'Morning OT', 'Evening OT', 'Total OT', 'Approved OT', 'Status'];
    }

    private function title(string $from, string $to): string
    {
        return $from === $to ? 'OT report — '.$from : 'OT report — '.$from.' to '.$to;
    }

    private function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, '.', '');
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

        /** @var Collection<int, Employment> $employments */
        $employments = $query->pluck('id');

        return $employments->map(fn ($id) => (int) $id)->all();
    }
}
