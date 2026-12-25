<?php

namespace Modules\Attendance\Livewire;

use App\Support\Company\CompanyContext;
use App\Support\Reports\ReportEmploymentFilter;
use App\Support\Reports\ReportsNav;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Exports\AttendanceReportExport;
use Modules\Attendance\Models\Shift;
use Modules\Attendance\Services\DailyAttendanceReportService;
use Modules\Attendance\Services\IndividualAttendanceSummaryService;
use Modules\Attendance\Services\OtReportService;
use Modules\CoreHr\Support\OrgUnitOptions;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceReportsIndex extends Component
{
    public const TYPES = [
        'present' => 'Present report',
        'absent' => 'Absent report',
        'invalid' => 'Incomplete report',
        'ot' => 'OT report',
        'summary' => 'Attendance summary individual',
    ];

    public string $reportType = 'present';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $callingName = '';

    public string|int|null $departmentId = null;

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
        $today = now(config('app.timezone'))->toDateString();
        $this->dateFrom = $today;
        $this->dateTo = $today;
    }

    public function updatedReportType(): void
    {
        if (! array_key_exists($this->reportType, self::TYPES)) {
            $this->reportType = 'present';
        }

        $this->clearResult();
    }

    public function runReport(
        DailyAttendanceReportService $daily,
        OtReportService $ot,
        IndividualAttendanceSummaryService $summary,
    ): void {
        $this->authorize('timecard.view');
        $this->error = null;

        try {
            $result = $this->build($daily, $ot, $summary);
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
    ): BinaryFileResponse {
        $this->authorize('timecard.view');
        $result = $this->build($daily, $ot, $summary);
        $slug = str_replace('_', '-', $this->reportType);

        return Excel::download(
            new AttendanceReportExport($result['title'], $result['headings'], $result['rows']),
            'attendance-'.$slug.'-report.xlsx',
        );
    }

    public function downloadPdf(DailyAttendanceReportService $daily): StreamedResponse
    {
        $this->authorize('timecard.view');

        if (! $this->canDownloadPdf()) {
            throw new RuntimeException('PDF download is available for present, absent, and incomplete reports when From and To are the same date.');
        }

        $date = $this->dateFrom;
        $org = '';
        $shift = $this->shiftId;
        $calling = trim($this->callingName);
        $department = $this->departmentId !== null && $this->departmentId !== ''
            ? (string) $this->departmentId
            : '';
        $employmentId = $this->employmentIdInt();

        [$view, $filename, $report] = match ($this->reportType) {
            'present' => [
                'attendance::pdf.daily-present-report',
                'employee-attendance-report-'.$date.'.pdf',
                $daily->buildPresent($date, $org, $shift, '', $calling, $department, '', $employmentId),
            ],
            'absent' => [
                'attendance::pdf.daily-attendance-report',
                'employee-absent-report-'.$date.'.pdf',
                $daily->build($date, $org, $shift, '', $calling, $department, '', $employmentId),
            ],
            default => [
                'attendance::pdf.daily-incomplete-report',
                'incomplete-attendance-report-'.$date.'.pdf',
                $daily->buildIncomplete($date, $org, $shift, '', $calling, $department, '', $employmentId),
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

        return view('attendance::livewire.attendance-reports-index', [
            'reportTypes' => self::TYPES,
            'employeeOptions' => ReportEmploymentFilter::employeeOptions($companyId, null, true),
            'departments' => $companyId === null ? [] : OrgUnitOptions::departments($companyId),
            'shifts' => Shift::query()->where('is_active', true)->orderBy('code')->get(),
            'canPdf' => $this->canDownloadPdf(),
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
    ): array {
        [$from, $to] = $this->resolvedRange();
        $org = '';
        $shift = $this->shiftId;
        $calling = trim($this->callingName);
        $department = $this->departmentId !== null && $this->departmentId !== ''
            ? (string) $this->departmentId
            : '';
        $employmentId = $this->employmentIdInt();

        return match ($this->reportType) {
            'present' => $daily->tabularPresent($from, $to, $org, $shift, $calling, $department, '', $employmentId),
            'absent' => $daily->tabularAbsent($from, $to, $org, $shift, $calling, $department, '', $employmentId),
            'invalid' => $daily->tabularIncomplete($from, $to, $org, $shift, $calling, $department, '', $employmentId),
            'ot' => $ot->run($from, $to, $org, $employmentId, $calling, $department),
            'summary' => $this->buildSummary($summary, $from, $to, $employmentId, $calling, $department),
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
        string $callingName = '',
        string $departmentId = '',
    ): array {
        if ($employmentId === null) {
            throw new RuntimeException('Select an employee for the attendance summary.');
        }

        $result = $summary->run($employmentId, $from, $to, $callingName, $departmentId);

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
        if ($this->dateFrom === '' || $this->dateTo === '') {
            throw new RuntimeException('Enter from and to dates.');
        }

        return [$this->dateFrom, $this->dateTo];
    }

    private function employmentIdInt(): ?int
    {
        if ($this->employmentId === null || $this->employmentId === '') {
            return null;
        }

        return (int) $this->employmentId;
    }

    private function canDownloadPdf(): bool
    {
        return in_array($this->reportType, ['present', 'absent', 'invalid'], true)
            && $this->dateFrom !== ''
            && $this->dateFrom === $this->dateTo;
    }

    private function clearResult(): void
    {
        $this->headings = [];
        $this->rows = [];
        $this->reportTitle = '';
    }
}
