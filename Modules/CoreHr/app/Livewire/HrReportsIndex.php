<?php

namespace Modules\CoreHr\Livewire;

use App\Support\Company\CompanyContext;
use App\Support\Reports\ReportEmploymentFilter;
use App\Support\Reports\ReportsNav;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CoreHr\Exports\HrReportExport;
use Modules\CoreHr\Services\EmployeeDetailReportService;
use Modules\CoreHr\Services\HrReportService;
use Modules\CoreHr\Support\OrgUnitOptions;
use Modules\Leave\Models\LeaveType;
use Modules\Organisation\Models\Company;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HrReportsIndex extends Component
{
    public string $reportType = 'active';

    public string|int|null $employmentId = null;

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $month = '';

    public string|int|null $leaveTypeId = null;

    public string $statusFilter = 'all';

    public string $callingName = '';

    public string|int|null $departmentId = null;

    /** @var list<string> */
    public array $selectedColumns = [];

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
        $this->authorize('employee.view');
        $now = now(config('app.timezone'));
        $this->month = $now->format('Y-m');
        $this->dateFrom = $now->copy()->startOfMonth()->toDateString();
        $this->dateTo = $now->toDateString();
        $this->resetColumnsForReportType();
    }

    public function updatedReportType(): void
    {
        $this->error = null;
        $this->headings = [];
        $this->rows = [];
        $this->reportTitle = '';
        $this->resetColumnsForReportType();
    }

    public function selectAllColumns(): void
    {
        $catalog = $this->detailService()->columnCatalog(Auth::user(), $this->reportType);
        $this->selectedColumns = array_keys(array_merge(
            $catalog['hrm'] ?? [],
            $catalog['payroll'] ?? [],
        ));
    }

    public function deselectAllColumns(): void
    {
        $this->selectedColumns = [];
    }

    public function runReport(HrReportService $reports): void
    {
        $this->authorize('employee.view');
        $this->error = null;

        try {
            $result = $reports->run($this->reportType, $this->company(), $this->filters());
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();
            $this->headings = [];
            $this->rows = [];
            $this->reportTitle = '';

            return;
        }

        $this->reportTitle = $result['title'];
        $this->headings = $result['headings'];
        $this->rows = $result['rows'];
    }

    public function download(HrReportService $reports): BinaryFileResponse
    {
        $this->authorize('employee.view');

        $result = $reports->run($this->reportType, $this->company(), $this->filters());
        $slug = str_replace(' ', '-', strtolower($this->reportType));

        return Excel::download(
            new HrReportExport($result['title'], $result['headings'], $result['rows']),
            'hr-report-'.$slug.'.xlsx',
        );
    }

    /** @return array<string, mixed> */
    private function filters(): array
    {
        return [
            'employment_id' => $this->employmentId !== null && $this->employmentId !== ''
                ? (int) $this->employmentId
                : null,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'month' => $this->month,
            'leave_type_id' => $this->leaveTypeId !== null && $this->leaveTypeId !== ''
                ? (int) $this->leaveTypeId
                : null,
            'status' => $this->statusFilter,
            'org_unit_id' => null,
            'employee_no' => '',
            'calling_name' => trim($this->callingName),
            'department_id' => $this->departmentId !== null && $this->departmentId !== ''
                ? (int) $this->departmentId
                : null,
            'selected_columns' => $this->selectedColumns,
            'user' => Auth::user(),
        ];
    }

    private function company(): Company
    {
        $id = CompanyContext::id();
        if ($id === null) {
            throw new RuntimeException('Select a company.');
        }

        return Company::query()->findOrFail($id);
    }

    private function detailService(): EmployeeDetailReportService
    {
        return app(EmployeeDetailReportService::class);
    }

    /** @return array<string, string> */
    private function screenReportTypes(): array
    {
        return array_diff_key(HrReportService::TYPES, [
            'detail' => true,
            'summary' => true,
            'inactive' => true,
        ]);
    }

    private function usesColumnPicker(): bool
    {
        return in_array($this->reportType, ['detail', 'active', 'inactive', 'resigned'], true);
    }

    private function resetColumnsForReportType(): void
    {
        if (! $this->usesColumnPicker()) {
            return;
        }

        // Detail: small default set.
        // Active/inactive/resigned: all HRM (+ payroll/bank) columns — not attendance/leave (those need a month).
        if ($this->reportType === 'detail') {
            $this->selectedColumns = EmployeeDetailReportService::DEFAULT_COLUMNS;

            return;
        }

        $catalog = $this->detailService()->columnCatalog(Auth::user(), $this->reportType);
        $this->selectedColumns = array_keys(array_merge(
            $catalog['hrm'] ?? [],
            $catalog['payroll'] ?? [],
        ));
    }

    public function render(): View
    {
        $this->authorize('employee.view');

        $companyId = CompanyContext::id();
        $employeeOptions = ReportEmploymentFilter::employeeOptions($companyId);

        $usesColumns = $this->usesColumnPicker();
        $catalog = $usesColumns ? $this->detailService()->columnCatalog(Auth::user(), $this->reportType) : [];
        $columnGroups = [
            'hrm' => $catalog['hrm'] ?? [],
            'payroll' => $catalog['payroll'] ?? [],
        ];

        $needsDetailPeriod = $usesColumns
            && $this->detailService()->needsPeriod($this->selectedColumns);

        return view('corehr::livewire.hr-reports-index', [
            'reportTypes' => $this->screenReportTypes(),
            'employeeOptions' => $employeeOptions,
            'departments' => $companyId === null ? [] : OrgUnitOptions::departments($companyId),
            'leaveTypes' => LeaveType::query()->orderBy('name')->get(['id', 'name']),
            'columnGroups' => $columnGroups,
            'needsDetailPeriod' => $needsDetailPeriod,
            'usesColumnPicker' => $usesColumns,
            'groupLabels' => [
                'hrm' => 'Employee (HRM)',
                'payroll' => 'Payroll',
            ],
        ])->layout('components.layouts.module', [
            'moduleName' => 'Reports',
            'title' => 'Employee reports',
            'moduleNav' => ReportsNav::items('employees'),
        ]);
    }
}
