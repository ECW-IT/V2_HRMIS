<?php

namespace Modules\CoreHr\Livewire;

use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Exceptions\InvalidNic;
use Modules\CoreHr\Exports\EmployeeHireTemplateExport;
use Modules\CoreHr\Exports\EmployeesExport;
use Modules\CoreHr\Exports\FingerprintEnrolmentTemplateExport;
use Modules\CoreHr\Imports\EmployeeHiresImport;
use Modules\CoreHr\Imports\FingerprintEnrolmentsImport;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Services\EmployeeExcelHireService;
use Modules\CoreHr\Services\EmploymentRequestService;
use Modules\CoreHr\Services\FingerprintExcelEnrolService;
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
    public string $search = '';

    /** Rows per page: 10, 20, 50, 100, or all. */
    public string $perPage = 'all';

    public string $filterEmployeeNo = '';

    public string $filterEmployeeName = '';

    public string $filterCallingName = '';

    public string|int|null $departmentId = null;

    public string|int|null $designationId = null;

    public string|int|null $employeeCategoryId = null;

    public string $type = '';

    /** ACTIVE, SUSPENDED, EXITED or ALL. */
    public string $status = 'ACTIVE';

    /** '' = all, '1' = payroll active, '0' = payroll inactive. */
    public string $payrollActive = '';

    public string $sortBy = 'employee_no';

    public string $sortDir = 'asc';

    public ?int $editingEmploymentId = null;

    public int $editStep = 1;

    public string $editSaveMessage = '';

    public string $editSaveError = '';

    public bool $showExitFromFlags = false;

    public string $exitFromFlagsMessage = '';

    public bool $showApprovalModal = false;

    public string $approvalEffectiveDate = '';

    public string $approvalReason = '';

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

    public function updatedDepartmentId(): void
    {
        $this->resetPage();
    }

    public function openEdit(int $employmentId): void
    {
        $this->authorize('employee.update');

        $employment = Employment::query()->findOrFail($employmentId);
        abort_if($employment->isResigned(), 403);

        $this->editingEmploymentId = $employment->id;
        $this->editStep = 1;
        $this->editSaveMessage = '';
        $this->editSaveError = '';
        $this->showExitFromFlags = false;
        $this->exitFromFlagsMessage = '';
    }

    public function closeEdit(): void
    {
        $this->editingEmploymentId = null;
        $this->editStep = 1;
        $this->editSaveMessage = '';
        $this->editSaveError = '';
        $this->showExitFromFlags = false;
        $this->exitFromFlagsMessage = '';
        $this->closeApprovalModal();
    }

    public function closeApprovalModal(): void
    {
        $this->showApprovalModal = false;
        $this->approvalEffectiveDate = '';
        $this->approvalReason = '';
        $this->resetErrorBag(['approvalEffectiveDate', 'approvalReason']);
    }

    #[On('open-exit-action')]
    public function openExitFromModuleFlags(): void
    {
        if ($this->editingEmploymentId === null) {
            return;
        }

        $this->authorize('employee.exit');
        $this->showExitFromFlags = true;
        $this->exitFromFlagsMessage = 'Complete the exit form to deactivate HRMIS.';
    }

    #[On('close-action')]
    public function closeExitFromFlags(): void
    {
        $this->showExitFromFlags = false;
        $this->exitFromFlagsMessage = '';
    }

    public function setEditStep(int $step): void
    {
        if ($step < 1 || $step > 3) {
            return;
        }

        $this->editStep = $step;
    }

    /** Open effective date / reason modal before sending changes for approval. */
    public function saveEditForm(): void
    {
        $this->authorize('employee.update');
        $this->editSaveMessage = '';
        $this->editSaveError = '';
        $this->approvalEffectiveDate = now(config('app.timezone'))->toDateString();
        $this->approvalReason = '';
        $this->resetErrorBag(['approvalEffectiveDate', 'approvalReason']);
        $this->showApprovalModal = true;
    }

    /** Confirm modal and ask every mounted edit step to save for approval. */
    public function confirmSaveForApproval(): void
    {
        $this->authorize('employee.update');

        $this->validate([
            'approvalEffectiveDate' => ['required', 'date_format:Y-m-d'],
            'approvalReason' => ['required', 'string', 'max:255'],
        ]);

        $reason = trim($this->approvalReason);
        $effectiveDate = $this->approvalEffectiveDate;
        $this->closeApprovalModal();
        $this->editSaveMessage = '';
        $this->editSaveError = '';
        $this->dispatch('save-edit-form', reason: $reason, effectiveDate: $effectiveDate);
    }

    #[On('edit-form-error')]
    public function showEditError(string $message = ''): void
    {
        if ($message === '') {
            return;
        }

        $this->editSaveError = $message;
    }

    #[On('employment-updated')]
    public function refreshList(string $message = ''): void
    {
        if ($message === '') {
            return;
        }

        if ($this->showExitFromFlags) {
            $this->showExitFromFlags = false;
            $this->exitFromFlagsMessage = '';
        }

        if (! str_starts_with($message, 'Sent for approval')) {
            $this->editSaveMessage = $this->editSaveMessage === ''
                ? $message
                : $this->editSaveMessage.' '.$message;

            return;
        }

        if ($this->editSaveMessage === '' || str_starts_with($this->editSaveMessage, 'Sent for approval')) {
            $this->editSaveMessage = 'Sent for approval.';

            return;
        }

        $this->editSaveMessage .= ' '.$message;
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

        $editing = $this->editingEmploymentId === null
            ? null
            : Employment::query()->with(['person', 'employeeCategory', 'staffWorkCategory'])->find($this->editingEmploymentId);

        // Skip the full list query while the edit modal is open; the table stays
        // on-screen via wire:ignore and is refreshed when the modal closes.
        $employees = $editing !== null
            ? $this->placeholderEmployeesPage()
            : $this->pagedEmployees();

        $companyId = CompanyContext::id();
        $departmentScope = $companyId ?? CompanyContext::permittedIds();

        return view('corehr::livewire.employees-index', [
            'employees' => $employees,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'departments' => once(fn () => OrgUnitOptions::departments($departmentScope)),
            'designations' => once(fn () => Designation::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])),
            'employeeCategories' => once(fn () => EmployeeCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])),
            'types' => EmploymentType::cases(),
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
            'showPayrollActiveFilter' => ! $this->hrmisActiveFilter(),
            'editing' => $editing,
            'editSteps' => [
                1 => 'Personal details',
                2 => 'Employment details',
                3 => 'Pay and bank',
            ],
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
            $parts[] = (int) $years.' '.((int) $years === 1 ? 'year' : 'years');
        }
        if ((int) $months > 0) {
            $parts[] = (int) $months.' '.((int) $months === 1 ? 'month' : 'months');
        }
        if ($parts === []) {
            $parts[] = (int) $days.' '.((int) $days === 1 ? 'day' : 'days');
        }

        return implode(' ', $parts);
    }

    private function applySearch(Builder $query): void
    {
        $employeeNo = trim($this->filterEmployeeNo);
        if ($employeeNo !== '') {
            $query->where('employments.employee_no', 'like', $this->like($employeeNo));
        }

        $employeeName = trim($this->filterEmployeeName);
        if ($employeeName !== '') {
            $like = $this->like($employeeName);
            $query->where(function (Builder $inner) use ($like) {
                $inner->where('p.name_with_initials', 'like', $like)
                    ->orWhere('p.first_name', 'like', $like)
                    ->orWhere('p.last_name', 'like', $like)
                    ->orWhere('p.full_name', 'like', $like);
            });
        }

        $callingName = trim($this->filterCallingName);
        if ($callingName !== '') {
            $query->where('p.calling_name', 'like', $this->like($callingName));
        }

        $term = trim($this->search);
        if ($term === '') {
            return;
        }

        $like = $this->like($term);

        try {
            $nic = Nic::normalise($term);
        } catch (InvalidNic) {
            $nic = null;
        }

        $query->where(function (Builder $inner) use ($like, $nic) {
            $inner->where('employments.employee_no', 'like', $like)
                ->orWhere('p.name_with_initials', 'like', $like)
                ->orWhere('p.calling_name', 'like', $like);

            if ($nic !== null) {
                $inner->orWhere('p.nic', $nic);
            } else {
                $inner->orWhere('p.nic', 'like', $like);
            }
        });
    }

    private function like(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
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

    /** Empty page used while the edit modal is open so openEdit skips the list query. */
    private function placeholderEmployeesPage(): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            [],
            0,
            1,
            1,
            ['path' => request()->url(), 'pageName' => 'page'],
        );
    }
}
