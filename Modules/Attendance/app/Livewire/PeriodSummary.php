<?php

namespace Modules\Attendance\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Enums\OverrideField;
use Modules\Attendance\Exports\PeriodSummaryColumns;
use Modules\Attendance\Exports\PeriodSummaryExport;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Attendance\Models\SummaryOverride;
use Modules\Attendance\Services\SummaryService;
use Modules\Attendance\Summaries\SummaryCalculator;
use Modules\Attendance\Summaries\SummaryFigures;
use Modules\Attendance\Support\AttendanceNav;
use Modules\Attendance\Support\OtHours;
use Modules\Calendar\Enums\PeriodStatus;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\EmployeeCategory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PeriodSummary extends Component
{
    public const OPEN_BANNER = 'Not closed — figures can still change.';

    public ?int $periodId = null;

    public string $search = '';

    public ?int $version = null;

    public bool $showOverride = false;

    public ?int $overrideEmploymentId = null;

    public string $overrideField = 'NOPAY_DAYS';

    public string $overrideValue = '';

    public string $overrideReason = '';

    public string $error = '';

    public function mount(): void
    {
        $this->authorize('timecard.view');
        $open = PayPeriod::query()
            ->where('status', PeriodStatus::OPEN)
            ->orderBy('year')
            ->orderBy('month')
            ->value('id');
        $this->periodId = $open ?? PayPeriod::query()->orderByDesc('year')->orderByDesc('month')->value('id');
        $this->syncVersion();
    }

    public function updatedPeriodId(): void
    {
        $this->version = null;
        $this->syncVersion();
    }

    public function updatedVersion(mixed $value): void
    {
        $this->version = ($value === '' || $value === null || (int) $value < 1) ? null : (int) $value;
    }

    public function openOverride(int $employmentId): void
    {
        $this->authorize('period.override');
        $this->showOverride = true;
        $this->overrideEmploymentId = $employmentId;
        $this->overrideField = OverrideField::NOPAY_DAYS->value;
        $this->overrideValue = '';
        $this->overrideReason = '';
        $this->error = '';
    }

    public function saveOverride(): void
    {
        $this->authorize('period.override');

        try {
            app(SummaryService::class)->setOverride(
                Employment::query()->findOrFail($this->overrideEmploymentId),
                $this->period(),
                OverrideField::from($this->overrideField),
                (float) $this->overrideValue,
                $this->overrideReason,
                $this->user(),
            );
            $this->showOverride = false;
        } catch (DomainException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function export(): BinaryFileResponse
    {
        $this->authorize('timecard.view');
        $table = $this->table($this->period());

        return Excel::download(new PeriodSummaryExport($table['export']), 'period-summary.xlsx');
    }

    public function render(): View
    {
        $this->authorize('timecard.view');
        $period = $this->periodId ? PayPeriod::query()->find($this->periodId) : null;
        $table = $period === null
            ? ['rows' => [], 'export' => [], 'versions' => collect()]
            : $this->table($period);

        return view('attendance::livewire.period-summary', [
            'periods' => PayPeriod::query()->orderByDesc('year')->orderByDesc('month')->get(),
            'period' => $period,
            'headings' => PeriodSummaryColumns::headings(),
            'rows' => $table['rows'],
            'versions' => $table['versions'],
            'banner' => $period !== null && $period->status === PeriodStatus::OPEN ? self::OPEN_BANNER : null,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Time',
            'title' => 'Period summary',
            'moduleNav' => AttendanceNav::items('period-summary'),
        ]);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, export: list<list<string>>, versions: Collection<int, int>}
     */
    private function table(PayPeriod $period): array
    {
        $versions = PeriodTimeSummary::query()
            ->where('pay_period_id', $period->id)
            ->distinct()
            ->orderBy('version')
            ->pluck('version')
            ->map(fn ($version) => (int) $version);

        $stored = collect();
        if ($this->version !== null) {
            $stored = PeriodTimeSummary::query()
                ->where('pay_period_id', $period->id)
                ->where('version', $this->version)
                ->orderBy('employment_id')
                ->get()
                ->keyBy('employment_id');
        }

        $useStored = $this->version !== null && $stored->isNotEmpty();
        $employments = $useStored
            ? Employment::query()->with('person')->whereIn('id', $stored->keys())->orderBy('id')->get()
            : app(SummaryService::class)->employmentsIn($period)->load('person');
        $employments = $this->filterEmployments($employments);

        $calculator = app(SummaryCalculator::class);
        $summaries = app(SummaryService::class);
        $rows = [];
        $totals = array_fill(0, count(PeriodSummaryColumns::headings()), 0.0);
        $totalLabels = [3, 4, 5, 6, 7, 8];
        $otMinutesTotal = 0;

        foreach ($employments as $employment) {
            if ($useStored) {
                $record = $stored->get($employment->id);
                $values = $this->fromStored($record);
            } else {
                $values = $this->fromFigures($summaries->current($employment, $period));
            }

            $raw = $calculator->for($employment, $period, false);
            $overrides = SummaryOverride::query()
                ->where('pay_period_id', $period->id)
                ->where('employment_id', $employment->id)
                ->whereNull('cancelled_at')
                ->get();

            $category = EmployeeCategory::query()->find($values['employee_category_id']);
            $cells = [
                (string) $employment->employee_no,
                (string) ($employment->person?->displayCallingName() ?? ''),
                (string) ($category?->name ?? ''),
                $this->days($values['worked']),
                $this->days($values['paid']),
                $this->days($values['credited']),
                $this->days($values['extra']),
                $this->days($values['nopay']),
                (string) $values['late_chargeable'],
                OtHours::display((int) $values['ot_normal']),
            ];

            foreach ($totalLabels as $index) {
                $totals[$index] += (float) $cells[$index];
            }
            $otMinutesTotal += (int) $values['ot_normal'];

            $nopayOverride = $overrides->first(fn (SummaryOverride $row) => $row->field === OverrideField::NOPAY_DAYS);
            $lateOverride = $overrides->first(fn (SummaryOverride $row) => $row->field === OverrideField::LATE_MINUTES_CHARGEABLE);

            $rows[] = [
                'employment_id' => $employment->id,
                'cells' => $cells,
                'nopay_highlight' => $nopayOverride !== null,
                'late_highlight' => $lateOverride !== null,
                'nopay_title' => $nopayOverride === null ? null : 'Was '.$this->days($raw->nopayDays).'. '.$nopayOverride->reason,
                'late_title' => $lateOverride === null ? null : 'Was '.$raw->lateMinutesChargeable.'. '.$lateOverride->reason,
            ];
        }

        $totalRow = array_map(fn ($index) => in_array($index, $totalLabels, true)
            ? (in_array($index, [8], true) ? (string) (int) round($totals[$index]) : $this->days($totals[$index]))
            : '', array_keys($totals));
        $totalRow[0] = 'Total';
        $totalRow[9] = OtHours::display($otMinutesTotal);

        $export = array_map(fn (array $row) => $row['cells'], $rows);
        $export[] = $totalRow;
        $rows[] = [
            'employment_id' => null,
            'cells' => $totalRow,
            'nopay_highlight' => false,
            'late_highlight' => false,
            'nopay_title' => null,
            'late_title' => null,
        ];

        return ['rows' => $rows, 'export' => $export, 'versions' => $versions];
    }

    /**
     * @param  Collection<int, Employment>  $employments
     * @return Collection<int, Employment>
     */
    private function filterEmployments(Collection $employments): Collection
    {
        $term = mb_strtolower(trim($this->search));
        if ($term === '') {
            return $employments;
        }

        return $employments
            ->filter(function (Employment $employment) use ($term): bool {
                $person = $employment->person;
                $values = [
                    (string) $employment->employee_no,
                    (string) ($person?->full_name ?? ''),
                    (string) ($person?->name_with_initials ?? ''),
                    (string) ($person?->calling_name ?? ''),
                ];

                foreach ($values as $value) {
                    if ($value !== '' && str_contains(mb_strtolower($value), $term)) {
                        return true;
                    }
                }

                return false;
            })
            ->values();
    }

    /** @return array<string, mixed> */
    private function fromFigures(SummaryFigures $figures): array
    {
        return [
            'employee_category_id' => $figures->categoryId,
            'mode' => $figures->attendanceMode->value,
            'employed' => $figures->employedDays,
            'expected' => $figures->expectedDays,
            'worked' => $figures->workedDays,
            'full' => $figures->fullDays,
            'half' => $figures->halfDays,
            'short' => $figures->shortDays,
            'short_leave' => $figures->shortLeaveCount,
            'paid' => $figures->paidLeaveDays,
            'unpaid' => $figures->unpaidLeaveDays,
            'credited' => $figures->creditedDays,
            'extra' => $figures->extraDays,
            'nopay' => $figures->nopayDays,
            'late_total' => $figures->lateMinutesTotal,
            'late_chargeable' => $figures->lateMinutesChargeable,
            'ot_normal' => $figures->otNormalMinutes,
            'ot_double' => $figures->otDoubleMinutes,
        ];
    }

    /** @return array<string, mixed> */
    private function fromStored(PeriodTimeSummary $row): array
    {
        return [
            'employee_category_id' => $row->employee_category_id !== null ? (int) $row->employee_category_id : null,
            'mode' => $row->attendance_mode->value,
            'employed' => (int) $row->employed_days,
            'expected' => (float) $row->expected_days,
            'worked' => (float) $row->worked_days,
            'full' => (int) $row->full_days,
            'half' => (int) $row->half_days,
            'short' => (int) $row->short_days,
            'short_leave' => (int) $row->short_leave_count,
            'paid' => (float) $row->paid_leave_days,
            'unpaid' => (float) $row->unpaid_leave_days,
            'credited' => (float) $row->credited_days,
            'extra' => (float) $row->extra_days,
            'nopay' => (float) $row->nopay_days,
            'late_total' => (int) $row->late_minutes_total,
            'late_chargeable' => (int) $row->late_minutes_chargeable,
            'ot_normal' => (int) $row->ot_normal_minutes,
            'ot_double' => (int) $row->ot_double_minutes,
        ];
    }

    private function days(float|int|string $value): string
    {
        return number_format((float) $value, 2);
    }

    private function syncVersion(): void
    {
        if ($this->periodId === null) {
            return;
        }

        $period = PayPeriod::query()->find($this->periodId);
        if ($period === null) {
            $this->version = null;

            return;
        }

        $this->version = null;
    }

    private function period(): PayPeriod
    {
        return PayPeriod::query()->findOrFail($this->periodId);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
