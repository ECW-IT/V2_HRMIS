<?php

namespace Modules\CoreHr\Livewire;

use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Exceptions\InvalidEmployeeField;
use Modules\CoreHr\Exceptions\InvalidNic;
use Modules\CoreHr\Exports\EmployeeFieldTemplateExport;
use Modules\CoreHr\Exports\EmployeeHireTemplateExport;
use Modules\CoreHr\Exports\EmployeesExport;
use Modules\CoreHr\Exports\FingerprintEnrolmentTemplateExport;
use Modules\CoreHr\Imports\EmployeeFieldImport;
use Modules\CoreHr\Imports\EmployeeHiresImport;
use Modules\CoreHr\Imports\FingerprintEnrolmentsImport;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Services\EmployeeExcelHireService;
use Modules\CoreHr\Services\EmployeeFieldExportService;
use Modules\CoreHr\Services\EmployeeFieldImportService;
use Modules\CoreHr\Services\EmploymentRequestService;
use Modules\CoreHr\Services\FingerprintExcelEnrolService;
use Modules\CoreHr\Support\EmployeeFieldCatalog;
use Modules\CoreHr\Support\EmployeesNav;
use Modules\CoreHr\Support\Nic;
use Modules\CoreHr\Support\OrgUnitOptions;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Services\OrgUnitService;
use Modules\Payroll\Exports\EmployeeComponentsTemplateExport;
use Modules\Payroll\Imports\EmployeeComponentsImport;
use Modules\Payroll\Services\EmployeeComponentExcelService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EmployeesIndex extends Component
{
    use WithFileUploads;
    use WithPagination;

    private const SORTS = [
        'employee_no' => 'employments.employee_no',
        'name' => 'p.name_with_initials',
        'hire_date' => 'employments.hire_date',
        'appointment_date' => 'employments.appointment_date',
    ];

    /** @var list<string> */
    private const PER_PAGE_OPTIONS = ['10', '20', '50', '100', 'all'];

    /** Combined search kept for NIC / legacy callers. */
    #[Url(as: 'search', except: '')]
    public string $search = '';

    /** Rows per page: 10, 20, 50, 100, or all. */
    public string $perPage = 'all';

    #[Url(as: 'emp_no', except: '')]
    public string $filterEmployeeNo = '';

    #[Url(as: 'name', except: '')]
    public string $filterEmployeeName = '';

    #[Url(as: 'calling_name', except: '')]
    public string $filterCallingName = '';

    #[Url(as: 'department', except: '')]
    public string|int|null $departmentId = null;

    #[Url(as: 'designation', except: '')]
    public string|int|null $designationId = null;

    #[Url(as: 'category', except: '')]
    public string|int|null $employeeCategoryId = null;

    #[Url(as: 'type', except: '')]
    public string $type = '';

    /** ACTIVE, SUSPENDED, EXITED or ALL. */
    #[Url(as: 'status', except: 'ACTIVE')]
    public string $status = 'ACTIVE';

    /** '' = all, '1' = payroll active, '0' = payroll inactive. */
    #[Url(as: 'payroll', except: '')]
    public string $payrollActive = '';

    public string $sortBy = 'employee_no';

    public string $sortDir = 'asc';

    public string $listMessage = '';

    public string $listError = '';

    public bool $showHireUpload = false;

    /** @var mixed */
    public $hireExcelFile = null;

    public string $hireImportMessage = '';

    /** @var list<string> */
    public array $hireImportErrors = [];

    public bool $showPayrollUpload = false;

    /** @var mixed */
    public $payrollExcelFile = null;

    public string $payrollEffectiveFrom = '';

    public string $payrollImportMessage = '';

    /** @var list<string> */
    public array $payrollImportErrors = [];

    /** @var list<string> */
    public array $payrollImportWarnings = [];

    public bool $showFingerprintUpload = false;

    /** @var mixed */
    public $fingerprintExcelFile = null;

    public string $fingerprintImportMessage = '';

    /** @var list<string> */
    public array $fingerprintImportErrors = [];

    public bool $showExportData = false;

    public bool $showFieldUpload = false;

    /** @var list<string> */
    public array $exportFieldKeys = [];

    /** @var list<string> */
    public array $uploadFieldKeys = [];

    /** @var mixed */
    public $fieldExcelFile = null;

    public string $fieldEffectiveFrom = '';

    public string $fieldImportMessage = '';

    /** @var list<string> */
    public array $fieldImportErrors = [];

    public function updatedDepartmentId(): void
    {
        $this->departmentId = $this->blankToNull($this->departmentId);
        $this->resetPage();
    }

    public function updatedDesignationId(): void
    {
        $this->designationId = $this->blankToNull($this->designationId);
    }

    public function updatedEmployeeCategoryId(): void
    {
        $this->employeeCategoryId = $this->blankToNull($this->employeeCategoryId);
    }

    /** Last filtered employees list, used by Back to list. */
    public static function listUrl(): string
    {
        $query = session('employees.list.employees', []);

        return route('employees.index', is_array($query) ? $query : []);
    }

    public function updated(string $name): void
    {
        if (! str_starts_with($name, 'paginators')) {
            $this->resetPage();
        }
    }

    public function sort(string $column): void
    {
        if (! array_key_exists($column, self::SORTS)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDir = 'asc';
        }

        $this->resetPage();
    }

    public function export(): BinaryFileResponse
    {
        $this->authorize('employee.view');

        return Excel::download(new EmployeesExport($this->query()), 'employees.xlsx');
    }

    public function downloadHireTemplate(): BinaryFileResponse
    {
        $this->authorize('employee.create');

        if (CompanyContext::id() === null) {
            abort(403, 'Select a company in the header first.');
        }

        return Excel::download(
            new EmployeeHireTemplateExport,
            'employee_hire_template.xlsx'
        );
    }

    public function openHireUpload(): void
    {
        $this->authorize('employee.create');
        $this->showHireUpload = true;
        $this->hireExcelFile = null;
        $this->hireImportMessage = '';
        $this->hireImportErrors = [];
    }

    public function closeHireUpload(): void
    {
        $this->showHireUpload = false;
        $this->hireExcelFile = null;
        $this->hireImportMessage = '';
        $this->hireImportErrors = [];
    }

    public function uploadHires(EmployeeExcelHireService $hireService): void
    {
        $this->authorize('employee.create');

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->hireImportErrors = ['Select a company in the header first.'];
            $this->hireImportMessage = '';

            return;
        }

        $this->validate([
            'hireExcelFile' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $import = new EmployeeHiresImport;
        Excel::import($import, $this->hireExcelFile->getRealPath());

        if ($import->rows === []) {
            $this->hireImportErrors = ['No data rows found in the Excel file.'];
            $this->hireImportMessage = '';

            return;
        }

        $company = Company::query()->find($companyId);
        if ($company === null) {
            session()->forget('company_id');
            $this->hireImportErrors = ['Select a company in the header first.'];
            $this->hireImportMessage = '';

            return;
        }

        $result = $hireService->process($company, $import->rows);

        $this->hireImportErrors = $result['errors'];
        $this->hireImportMessage = 'Upload completed. Success: '.$result['success_count']
            .', Errors: '.$result['error_count'].'.';

        if ($result['hired'] !== []) {
            $this->hireImportMessage .= ' Hired: '.implode(', ', $result['hired']).'.';
        }

        $this->hireExcelFile = null;
        $this->resetPage();
    }

    public function downloadPayrollTemplate(): BinaryFileResponse
    {
        $this->authorize('compensation.manage');

        if (CompanyContext::id() === null) {
            abort(403, 'Select a company in the header first.');
        }

        return Excel::download(
            new EmployeeComponentsTemplateExport,
            'employee_payroll_components_template.xlsx'
        );
    }

    public function openPayrollUpload(): void
    {
        $this->authorize('compensation.manage');
        $this->showPayrollUpload = true;
        $this->payrollExcelFile = null;
        $this->payrollEffectiveFrom = CarbonImmutable::now(config('app.timezone'))->startOfMonth()->toDateString();
        $this->payrollImportMessage = '';
        $this->payrollImportErrors = [];
        $this->payrollImportWarnings = [];
    }

    public function closePayrollUpload(): void
    {
        $this->showPayrollUpload = false;
        $this->payrollExcelFile = null;
        $this->payrollImportMessage = '';
        $this->payrollImportErrors = [];
        $this->payrollImportWarnings = [];
    }

    public function uploadPayrollComponents(EmployeeComponentExcelService $payrollService): void
    {
        $this->authorize('compensation.manage');

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->payrollImportErrors = ['Select a company in the header first.'];
            $this->payrollImportWarnings = [];
            $this->payrollImportMessage = '';

            return;
        }

        $this->validate([
            'payrollExcelFile' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
            'payrollEffectiveFrom' => ['required', 'date'],
        ]);

        $import = new EmployeeComponentsImport;
        Excel::import($import, $this->payrollExcelFile->getRealPath());

        if ($import->rows === []) {
            $this->payrollImportErrors = ['No data rows found in the Excel file.'];
            $this->payrollImportWarnings = [];
            $this->payrollImportMessage = '';

            return;
        }

        $company = Company::query()->find($companyId);
        if ($company === null) {
            session()->forget('company_id');
            $this->payrollImportErrors = ['Select a company in the header first.'];
            $this->payrollImportWarnings = [];
            $this->payrollImportMessage = '';

            return;
        }

        $result = $payrollService->process($company, $import->rows, $this->payrollEffectiveFrom);

        $this->payrollImportErrors = $result['errors'];
        $this->payrollImportWarnings = $result['warnings'];
        $this->payrollImportMessage = 'Upload completed. Success: '.$result['success_count']
            .', Errors: '.$result['error_count']
            .', Warnings: '.count($result['warnings']).'.';

        if ($result['updated'] !== []) {
            $this->payrollImportMessage .= ' Updated: '.implode(', ', $result['updated']).'.';
        }

        $this->payrollExcelFile = null;
        $this->resetPage();
    }

    public function downloadFingerprintTemplate(): BinaryFileResponse
    {
        $this->authorize('attendance.device.manage');

        if (CompanyContext::id() === null) {
            abort(403, 'Select a company in the header first.');
        }

        return Excel::download(
            new FingerprintEnrolmentTemplateExport,
            'fingerprint_enrolment_template.xlsx'
        );
    }

    public function openFingerprintUpload(): void
    {
        $this->authorize('attendance.device.manage');
        $this->showFingerprintUpload = true;
        $this->fingerprintExcelFile = null;
        $this->fingerprintImportMessage = '';
        $this->fingerprintImportErrors = [];
    }

    public function closeFingerprintUpload(): void
    {
        $this->showFingerprintUpload = false;
        $this->fingerprintExcelFile = null;
        $this->fingerprintImportMessage = '';
        $this->fingerprintImportErrors = [];
    }

    public function uploadFingerprints(FingerprintExcelEnrolService $enrolService): void
    {
        $this->authorize('attendance.device.manage');

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->fingerprintImportErrors = ['Select a company in the header first.'];
            $this->fingerprintImportMessage = '';

            return;
        }

        $this->validate([
            'fingerprintExcelFile' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $import = new FingerprintEnrolmentsImport;
        Excel::import($import, $this->fingerprintExcelFile->getRealPath());

        if ($import->rows === []) {
            $this->fingerprintImportErrors = ['No data rows found in the Excel file.'];
            $this->fingerprintImportMessage = '';

            return;
        }

        $company = Company::query()->find($companyId);
        if ($company === null) {
            session()->forget('company_id');
            $this->fingerprintImportErrors = ['Select a company in the header first.'];
            $this->fingerprintImportMessage = '';

            return;
        }

        $result = $enrolService->process($company, $import->rows);

        $this->fingerprintImportErrors = $result['errors'];
        $this->fingerprintImportMessage = 'Upload completed. Success: '.$result['success_count']
            .', Errors: '.$result['error_count'].'.';

        if ($result['enrolled'] !== []) {
            $this->fingerprintImportMessage .= ' Enrolled: '.implode(', ', $result['enrolled']).'.';
        }

        $this->fingerprintExcelFile = null;
        $this->resetPage();
    }

    public function openExportData(): void
    {
        $this->authorize('employee.view');
        abort_unless($this->showExportDataActions(), 403);
        $this->showExportData = true;
        $this->exportFieldKeys = [];
        $this->listError = '';
    }

    public function closeExportData(): void
    {
        $this->showExportData = false;
        $this->exportFieldKeys = [];
    }

    public function selectAllExportFields(): void
    {
        $this->exportFieldKeys = array_keys(app(EmployeeFieldCatalog::class)->fields(auth()->user(), false));
    }

    public function deselectAllExportFields(): void
    {
        $this->exportFieldKeys = [];
    }

    public function downloadExportData(EmployeeFieldExportService $export): BinaryFileResponse
    {
        $this->authorize('employee.view');
        abort_unless($this->showExportDataActions(), 403);

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            abort(403, 'Select a company in the header first.');
        }

        $fieldKeys = $this->normalizedKeys($this->exportFieldKeys);
        if ($fieldKeys === []) {
            abort(422, 'Select at least one field to export.');
        }

        foreach ($fieldKeys as $fieldKey) {
            if (app(EmployeeFieldCatalog::class)->field($fieldKey, auth()->user(), false) === null) {
                abort(422, 'Select a field to export.');
            }
        }

        $company = Company::query()->findOrFail($companyId);

        return Excel::download(
            new EmployeeFieldTemplateExport($company, $fieldKeys, auth()->user()),
            $export->filename($fieldKeys),
        );
    }

    public function openFieldUpload(): void
    {
        abort_unless($this->showExportDataActions(), 403);
        $this->authorizeFieldUploadAccess();
        $this->showFieldUpload = true;
        $this->uploadFieldKeys = [];
        $this->fieldExcelFile = null;
        $this->fieldEffectiveFrom = CarbonImmutable::now(config('app.timezone'))->startOfMonth()->toDateString();
        $this->fieldImportMessage = '';
        $this->fieldImportErrors = [];
    }

    public function closeFieldUpload(): void
    {
        $this->showFieldUpload = false;
        $this->uploadFieldKeys = [];
        $this->fieldExcelFile = null;
        $this->fieldImportMessage = '';
        $this->fieldImportErrors = [];
    }

    public function selectAllUploadFields(): void
    {
        $this->uploadFieldKeys = array_keys(app(EmployeeFieldCatalog::class)->fields(auth()->user(), true));
    }

    public function deselectAllUploadFields(): void
    {
        $this->uploadFieldKeys = [];
    }

    public function uploadFieldData(EmployeeFieldImportService $importService): void
    {
        abort_unless($this->showExportDataActions(), 403);
        $this->authorizeFieldUploadAccess();

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->fieldImportErrors = ['Select a company in the header first.'];
            $this->fieldImportMessage = '';

            return;
        }

        $fieldKeys = $this->normalizedKeys($this->uploadFieldKeys);
        $needsDate = false;
        if ($fieldKeys === []) {
            $this->fieldImportErrors = ['Select at least one field you can upload.'];
            $this->fieldImportMessage = '';

            return;
        }

        foreach ($fieldKeys as $fieldKey) {
            $field = app(EmployeeFieldCatalog::class)->field($fieldKey, auth()->user(), true);
            if ($field === null) {
                $this->fieldImportErrors = ['Select a field you can upload.'];
                $this->fieldImportMessage = '';

                return;
            }
            $needsDate = $needsDate || (bool) $field['needs_effective_from'];
        }

        $rules = [
            'fieldExcelFile' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ];
        if ($needsDate) {
            $rules['fieldEffectiveFrom'] = ['required', 'date'];
        }
        $this->validate($rules);

        $import = new EmployeeFieldImport;
        Excel::import($import, $this->fieldExcelFile->getRealPath());

        if ($import->rows === []) {
            $this->fieldImportErrors = ['No data rows found in the Excel file.'];
            $this->fieldImportMessage = '';

            return;
        }

        $company = Company::query()->find($companyId);
        if ($company === null) {
            session()->forget('company_id');
            $this->fieldImportErrors = ['Select a company in the header first.'];
            $this->fieldImportMessage = '';

            return;
        }

        try {
            $result = $importService->process(
                $company,
                $fieldKeys,
                $import->rows,
                auth()->user(),
                $needsDate ? $this->fieldEffectiveFrom : null,
            );
        } catch (InvalidEmployeeField $e) {
            $this->fieldImportErrors = [$e->getMessage()];
            $this->fieldImportMessage = '';

            return;
        }

        $this->fieldImportErrors = $result['errors'];
        $this->fieldImportMessage = 'Upload completed. Success: '.$result['success_count']
            .', Errors: '.$result['error_count']
            .', Skipped: '.$result['skipped_count'].'.';

        if ($result['updated'] !== []) {
            $this->fieldImportMessage .= ' Updated: '.implode(', ', $result['updated']).'.';
        }

        $this->fieldExcelFile = null;
        $this->resetPage();
    }

    /** The filtered list query. Shared by the table and the export. */
    protected function query(): Builder
    {
        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        // Current assignment; the last one for exited employees, the first one before the hire date.
        $ref = "LEAST(COALESCE(employments.exit_date, '9999-12-31'), GREATEST(?, employments.hire_date))";

        $query = Employment::query()
            ->select('employments.*')
            ->addSelect([
                'p.name_with_initials as name_with_initials',
                'p.calling_name as calling_name',
                'p.first_name as first_name',
                'p.last_name as last_name',
                'p.photo_path as photo_path',
                'p.nic as person_nic',
                DB::raw("CASE
                    WHEN ou.type = 'DEPARTMENT' THEN ou.name
                    WHEN ou.type = 'SECTION' THEN pou.name
                    WHEN ou.type = 'SUBSECTION' THEN gou.name
                    ELSE COALESCE(gou.name, pou.name, ou.name)
                END as department_name"),
                DB::raw("CASE
                    WHEN ou.type = 'SECTION' THEN ou.name
                    WHEN ou.type = 'SUBSECTION' THEN pou.name
                    ELSE NULL
                END as section_name"),
                DB::raw("CASE
                    WHEN ou.type = 'SUBSECTION' THEN ou.name
                    ELSE NULL
                END as subsection_name"),
                'j.name as designation_name',
                'ec.name as category_name',
            ])
            ->where('employments.hrmis_active', $this->hrmisActiveFilter())
            ->join('persons as p', 'p.id', '=', 'employments.person_id')
            ->leftJoin('assignments as a', function (JoinClause $join) use ($ref, $today) {
                $join->on('a.employment_id', '=', 'employments.id')
                    ->whereRaw("a.effective_from <= {$ref}", [$today])
                    ->whereRaw("(a.effective_to IS NULL OR a.effective_to >= {$ref})", [$today]);
            })
            ->leftJoin('org_units as ou', 'ou.id', '=', 'a.org_unit_id')
            ->leftJoin('org_units as pou', 'pou.id', '=', 'ou.parent_id')
            ->leftJoin('org_units as gou', 'gou.id', '=', 'pou.parent_id')
            ->leftJoin('designations as j', 'j.id', '=', 'a.designation_id')
            ->leftJoin('employee_categories as ec', 'ec.id', '=', 'employments.employee_category_id');

        $this->applySearch($query);

        if ($this->departmentId !== null && $this->departmentId !== '') {
            $unit = OrgUnit::query()->find((int) $this->departmentId);
            if ($unit === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('a.org_unit_id', app(OrgUnitService::class)->descendantIds($unit));
            }
        }

        if ($this->designationId !== null && $this->designationId !== '') {
            $query->where('a.designation_id', (int) $this->designationId);
        }

        if ($this->employeeCategoryId !== null && $this->employeeCategoryId !== '') {
            $query->where('employments.employee_category_id', (int) $this->employeeCategoryId);
        }

        if (EmploymentType::tryFrom($this->type) !== null) {
            $query->where('employments.type', $this->type);
        }

        if (EmploymentStatus::tryFrom($this->status) !== null) {
            $query->where('employments.status', $this->status);
        }

        if ($this->payrollActive === '1' || $this->payrollActive === '0') {
            $query->where('employments.payroll_active', $this->payrollActive === '1');
        }

        $column = self::SORTS[$this->sortBy] ?? self::SORTS['employee_no'];

        return $query
            ->orderBy($column, $this->sortDir === 'desc' ? 'desc' : 'asc')
            ->orderBy('employments.id');
    }

    public function render(): View
    {
        $this->authorize('employee.view');

        session()->put('employees.list.'.$this->navKey(), $this->listQueryParameters());

        $companyId = CompanyContext::id();
        $departmentScope = $companyId ?? CompanyContext::permittedIds();

        return view('corehr::livewire.employees-index', [
            'employees' => $this->pagedEmployees(),
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'departments' => once(fn () => OrgUnitOptions::departments($departmentScope)),
            'designations' => once(fn () => Designation::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])),
            'employeeCategories' => once(fn () => EmployeeCategory::query()->where('is_active', true)->orderBy('level')->orderBy('name')->get(['id', 'name'])),
            'types' => EmploymentType::hireOptions(),
            'statuses' => [
                'ACTIVE' => 'Active',
                'SUSPENDED' => 'Suspended',
                'EXITED' => 'Exited',
                'ALL' => 'All',
            ],
            'emptyMessage' => $this->emptyMessage(),
            'showHireButton' => $this->showHireButton(),
            'showFingerprintActions' => $this->showFingerprintActions(),
            'showModuleFlagActions' => $this->showModuleFlagActions(),
            'showExportDataActions' => $this->showExportDataActions(),
            'showPayrollActiveFilter' => ! $this->hrmisActiveFilter(),
            'exportFieldGroups' => $this->showExportDataActions()
                ? app(EmployeeFieldCatalog::class)->grouped(auth()->user(), false)
                : [],
            'uploadFieldGroups' => $this->showExportDataActions()
                ? app(EmployeeFieldCatalog::class)->grouped(auth()->user(), true)
                : [],
            'uploadFieldNeedsDate' => $this->uploadFieldNeedsDate(),
        ])->layout('components.layouts.module', [
            'moduleName' => 'Employees',
            'title' => $this->pageTitle(),
            'moduleNav' => EmployeesNav::items($this->navKey()),
        ]);
    }

    protected function hrmisActiveFilter(): bool
    {
        return true;
    }

    protected function pageTitle(): string
    {
        return 'Employees';
    }

    protected function navKey(): string
    {
        return 'employees';
    }

    protected function emptyMessage(): string
    {
        return 'No employees match these filters.';
    }

    protected function showHireButton(): bool
    {
        return true;
    }

    protected function showFingerprintActions(): bool
    {
        return true;
    }

    protected function showExportDataActions(): bool
    {
        return true;
    }

    protected function showModuleFlagActions(): bool
    {
        return false;
    }

    public function toggleHrmisActive(int $employmentId): void
    {
        $this->submitResignedFlagToggle($employmentId, 'hrmis_active', 'HRMIS');
    }

    public function toggleAttendanceActive(int $employmentId): void
    {
        $this->submitResignedFlagToggle($employmentId, 'attendance_active', 'Attendance');
    }

    public function togglePayrollActive(int $employmentId): void
    {
        $this->submitResignedFlagToggle($employmentId, 'payroll_active', 'Payroll');
    }

    private function submitResignedFlagToggle(int $employmentId, string $field, string $label): void
    {
        $this->authorize('employee.update');
        abort_unless($this->showModuleFlagActions(), 403);

        $this->listMessage = '';
        $this->listError = '';

        $employment = Employment::query()->findOrFail($employmentId);
        abort_unless($employment->isResigned(), 403);

        $turningOn = ! (bool) $employment->{$field};
        $payload = [
            'flags' => [$field => $turningOn],
        ];
        if ($field === 'attendance_active' && ! $turningOn) {
            $payload['on'] = CarbonImmutable::now(config('app.timezone'))->toDateString();
        }

        try {
            $request = app(EmploymentRequestService::class)->request(
                auth()->user(),
                'UPDATE_MODULE_FLAGS',
                $employment,
                $payload,
            );
        } catch (\Throwable $e) {
            $this->listError = $e->getMessage();

            return;
        }

        $this->listMessage = 'Sent for approval (request #'.$request->id.'). '
            .$label.' will turn '.($turningOn ? 'on.' : 'off.');
    }

    public function servicePeriod(Employment $employment): string
    {
        $from = CarbonImmutable::parse($employment->hire_date->toDateString());
        $to = $employment->exit_date !== null
            ? CarbonImmutable::parse($employment->exit_date->toDateString())
            : CarbonImmutable::now(config('app.timezone'))->startOfDay();

        if ($to->lessThan($from)) {
            return 'Starts '.$from->format('Y-m-d');
        }

        $years = $from->diffInYears($to);
        $months = $from->addYears((int) $years)->diffInMonths($to);
        $days = $from->addYears((int) $years)->addMonths((int) $months)->diffInDays($to);

        $parts = [];
        if ((int) $years > 0) {
            $parts[] = (int) $years.' y';
        }
        if ((int) $months > 0) {
            $parts[] = (int) $months.' M';
        }
        if ($parts === []) {
            $parts[] = (int) $days.' d';
        }

        return implode(' ', $parts);
    }

    private function authorizeFieldUploadAccess(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && (
                $user->can('employee.update')
                || $user->can('compensation.manage')
                || $user->can('employee.bank.manage')
                || $user->can('attendance.device.manage')
            ),
            403,
        );
    }

    private function uploadFieldNeedsDate(): bool
    {
        foreach ($this->normalizedKeys($this->uploadFieldKeys) as $fieldKey) {
            $field = app(EmployeeFieldCatalog::class)->field($fieldKey, auth()->user(), true);
            if ((bool) ($field['needs_effective_from'] ?? false)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<mixed>  $keys
     * @return list<string>
     */
    private function normalizedKeys(array $keys): array
    {
        return array_values(array_unique(array_filter(
            $keys,
            fn ($key) => is_string($key) && $key !== '',
        )));
    }

    private function applySearch(Builder $query): void
    {
        $employeeNo = trim($this->filterEmployeeNo);
        if ($employeeNo !== '') {
            $query->where('employments.employee_no', 'like', $this->like($employeeNo));
        }

        $employeeName = trim($this->filterEmployeeName);
        if ($employeeName !== '') {
            $like = $this->likePrefix($employeeName);
            $query->where(function (Builder $inner) use ($like) {
                $inner->where('p.name_with_initials', 'like', $like)
                    ->orWhere('p.first_name', 'like', $like)
                    ->orWhere('p.last_name', 'like', $like)
                    ->orWhere('p.full_name', 'like', $like);
            });
        }

        $callingName = trim($this->filterCallingName);
        if ($callingName !== '') {
            $query->where('p.calling_name', 'like', $this->likePrefix($callingName));
        }

        $term = trim($this->search);
        if ($term === '') {
            return;
        }

        $like = $this->like($term);
        $nameLike = $this->likePrefix($term);

        try {
            $nic = Nic::normalise($term);
        } catch (InvalidNic) {
            $nic = null;
        }

        $query->where(function (Builder $inner) use ($like, $nameLike, $nic) {
            $inner->where('employments.employee_no', 'like', $like)
                ->orWhere('p.name_with_initials', 'like', $nameLike)
                ->orWhere('p.calling_name', 'like', $nameLike);

            if ($nic !== null) {
                $inner->orWhere('p.nic', $nic);
            } else {
                $inner->orWhere('p.nic', 'like', $like);
            }
        });
    }

    /** @return array<string, string> */
    private function listQueryParameters(): array
    {
        $defaultStatus = $this->navKey() === 'resigned' ? 'ALL' : 'ACTIVE';

        $query = array_filter([
            'search' => trim($this->search),
            'emp_no' => trim($this->filterEmployeeNo),
            'name' => trim($this->filterEmployeeName),
            'calling_name' => trim($this->filterCallingName),
            'department' => $this->blankToNull($this->departmentId),
            'designation' => $this->blankToNull($this->designationId),
            'category' => $this->blankToNull($this->employeeCategoryId),
            'type' => $this->type,
            'status' => $this->status !== $defaultStatus ? $this->status : '',
            'payroll' => $this->payrollActive,
        ], fn ($value) => $value !== null && $value !== '');

        return array_map(strval(...), $query);
    }

    private function blankToNull(mixed $value): mixed
    {
        return ($value === null || $value === '') ? null : $value;
    }

    private function like(string $term): string
    {
        return '%'.$this->escapeLike($term).'%';
    }

    /** Name filters: match from the start of the value (LIKE 'term%'). */
    private function likePrefix(string $term): string
    {
        return $this->escapeLike($term).'%';
    }

    private function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    /** @return LengthAwarePaginator<int, Employment> */
    private function pagedEmployees(): LengthAwarePaginator
    {
        if (! in_array($this->perPage, self::PER_PAGE_OPTIONS, true)) {
            $this->perPage = 'all';
        }

        if ($this->perPage === 'all') {
            $rows = $this->query()->get();
            $total = $rows->count();

            return new LengthAwarePaginator(
                $rows,
                $total,
                max(1, $total),
                1,
                ['path' => request()->url(), 'pageName' => 'page'],
            );
        }

        return $this->query()->paginate(max(1, (int) $this->perPage));
    }
}
