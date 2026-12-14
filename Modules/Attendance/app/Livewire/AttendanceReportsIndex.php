<?php

namespace Modules\Attendance\Livewire;

use App\Support\Company\CompanyContext;
use App\Support\Reports\ReportsNav;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Exports\AttendanceReportExport;
use Modules\Attendance\Models\Shift;
use Modules\Attendance\Services\CorrectionReportService;
use Modules\Attendance\Services\DailyAttendanceReportService;
use Modules\Attendance\Services\IndividualAttendanceSummaryService;
use Modules\Attendance\Services\OtReportService;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Support\OrgUnitOptions;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceReportsIndex extends Component
{
    public const TYPES = [
        'present' => 'Present report',
        'absent' => 'Absent report',
        'invalid' => 'Invalid report',
        'ot' => 'OT report',
        'summary' => 'Attendance summary individual',
        'correction' => 'Correction report',
    ];

    public string $reportType = 'present';

    public string $dateMode = 'daily';

    public string $date = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $orgUnitId = '';

    public string $shiftId = '';

    public string|int|null $employmentId = null;

    public ?string $error = null;

    /** @var list<string> */
    public array $headings = [];

    /** @var list<list<string|null>> */
    public array $rows = [];

    public string $reportTitle = '';

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function mount(): void
    {
        $this->authorize('timecard.view');
        $now = now(config('app.timezone'));
        $this->date = $now->toDateString();
        $this->dateFrom = $now->copy()->startOfMonth()->toDateString();
        $this->dateTo = $now->toDateString();
    }

    public function updatedReportType(): void
    {
        $this->clearResult();
        if ($this->reportType === 'summary') {
            $this->dateMode = 'range';
        }
    }

    public function updatedDateMode(): void
    {
        $this->clearResult();
    }

    public function runReport(
        DailyAttendanceReportService $daily,
        OtReportService $ot,
        IndividualAttendanceSummaryService $summary,
        CorrectionReportService $corrections,
    ): void {
        $this->authorize('timecard.view');
        $this->error = null;

        try {
            $result = $this->build($daily, $ot, $summary, $corrections);
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();
            $this->clearResult();

            return;
        }

        $this->reportTitle = $result['title'];
        $this->headings = $result['headings'];
        $this->rows = $result['rows'];
    }

    public function downloadExcel(
        DailyAttendanceReportService $daily,
        OtReportService $ot,
        IndividualAttendanceSummaryService $summary,
        CorrectionReportService $corrections,
    ): BinaryFileResponse {
        $this->authorize('timecard.view');
        $result = $this->build($daily, $ot, $summary, $corrections);
        $slug = str_replace('_', '-', $this->reportType);

        return Excel::download(
            new AttendanceReportExport($result['title'], $result['headings'], $result['rows']),
            'attendance-'.$slug.'-report.xlsx',
        );
    }

    public function downloadPdf(DailyAttendanceReportService $daily): StreamedResponse
    {
        $this->authorize('timecard.view');

        if ($this->dateMode !== 'daily' || ! in_array($this->reportType, ['present', 'absent', 'invalid'], true)) {
            throw new RuntimeException('PDF download is available for daily present, absent, and invalid reports.');
        }

        $date = $this->resolvedDailyDate();
        $org = $this->orgUnitId;
        $shift = $this->shiftId;

        [$view, $filename, $report] = match ($this->reportType) {
            'present' => [
                'attendance::pdf.daily-present-report',
                'employee-attendance-report-'.$date.'.pdf',
                $daily->buildPresent($date, $org, $shift),
            ],
            'absent' => [
                'attendance::pdf.daily-attendance-report',
                'employee-absent-report-'.$date.'.pdf',
                $daily->build($date, $org, $shift),
            ],
            default => [
                'attendance::pdf.daily-incomplete-report',
                'incomplete-attendance-report-'.$date.'.pdf',
                $daily->buildIncomplete($date, $org, $shift),
            ],
        };

        $pdf = Pdf::loadView($view, ['report' => $report])->setPaper('a4', 'portrait');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function render(): View
    {
        $this->authorize('timecard.view');

        $companyId = CompanyContext::id();
        $employees = $companyId === null
            ? collect()
            : Employment::query()
                ->where('company_id', $companyId)
                ->with('person')
                ->orderBy('employee_no')
                ->get()
                ->mapWithKeys(fn (Employment $e) => [
                    $e->id => $e->employee_no.' — '.$e->person->displayCallingName(),
                ]);

        return view('attendance::livewire.attendance-reports-index', [
            'reportTypes' => self::TYPES,
            'employees' => $employees,
            'units' => OrgUnitOptions::forCompany(null),
            'shifts' => Shift::query()->where('is_active', true)->orderBy('code')->get(),
            'canPdf' => $this->dateMode === 'daily'
                && in_array($this->reportType, ['present', 'absent', 'invalid'], true),
        ])->layout('components.layouts.module', [
            'moduleName' => 'Reports',
            'title' => 'Attendance reports',
            'moduleNav' => ReportsNav::items('attendance'),
        ]);
    }

    /**
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function build(
        DailyAttendanceReportService $daily,
        OtReportService $ot,
        IndividualAttendanceSummaryService $summary,
        CorrectionReportService $corrections,
    ): array {
        [$from, $to] = $this->resolvedRange();
        $org = $this->orgUnitId;
        $shift = $this->shiftId;
        $employmentId = $this->employmentId !== null && $this->employmentId !== ''
            ? (int) $this->employmentId
            : null;

        return match ($this->reportType) {
            'present' => $daily->tabularPresent($from, $to, $org, $shift),
            'absent' => $daily->tabularAbsent($from, $to, $org, $shift),
            'invalid' => $daily->tabularIncomplete($from, $to, $org, $shift),
            'ot' => $ot->run($from, $to, $org, $employmentId),
            'summary' => $this->buildSummary($summary, $from, $to, $employmentId),
            'correction' => $corrections->run($from, $to, $org, $employmentId),
            default => throw new RuntimeException('Unknown report type.'),
        };
    }

    /**
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function buildSummary(
        IndividualAttendanceSummaryService $summary,
        string $from,
        string $to,
        ?int $employmentId,
    ): array {
        if ($employmentId === null) {
            throw new RuntimeException('Select an employee for the attendance summary.');
        }

        $result = $summary->run($employmentId, $from, $to);

        return [
            'title' => $result['title'],
            'headings' => $result['headings'],
            'rows' => $result['rows'],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolvedRange(): array
    {
        if ($this->reportType === 'summary' || $this->dateMode === 'range') {
            if ($this->dateFrom === '' || $this->dateTo === '') {
                throw new RuntimeException('Enter from and to dates.');
            }

            return [$this->dateFrom, $this->dateTo];
        }

        $date = $this->resolvedDailyDate();

        return [$date, $date];
    }

    private function resolvedDailyDate(): string
    {
        if ($this->date === '') {
            throw new RuntimeException('Enter a date.');
        }

        return $this->date;
    }

    private function clearResult(): void
    {
        $this->headings = [];
        $this->rows = [];
        $this->reportTitle = '';
    }
}
