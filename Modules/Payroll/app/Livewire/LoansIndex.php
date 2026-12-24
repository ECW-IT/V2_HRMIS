<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Modules\AccessControl\Support\PageAccess;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Enums\InstalmentStatus;
use Modules\Payroll\Enums\LoanStatus;
use Modules\Payroll\Exports\LoansExport;
use Modules\Payroll\Models\Loan;
use Modules\Payroll\Models\LoanInstalment;
use Modules\Payroll\Models\LoanType;
use Modules\Payroll\Services\LoanCashierSyncService;
use Modules\Payroll\Services\LoanService;
use Modules\Payroll\Support\PayrollNav;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LoansIndex extends Component
{
    use WithFileUploads;

    public bool $showForm = false;

    public bool $showSchedule = false;

    public bool $showBreakForm = false;

    public bool $showCombineForm = false;

    public bool $showSyncForm = false;

    public bool $showGraceReason = false;

    public ?int $editingLoanId = null;

    public ?int $scheduleLoanId = null;

    public ?int $breakLoanId = null;

    public ?int $combineEmploymentId = null;

    public ?int $graceInstalmentId = null;

    public string $filterEmployee = '';

    public string $filterStatus = 'OPEN';

    public string $syncMonth = '';

    /** @var list<array<string, mixed>> */
    public array $syncPreview = [];

    /** @var list<string> */
    public array $selectedSyncKeys = [];

    /** @var array<int, string> */
    public array $syncLoanTypeCodes = [];

    /** @var array<int, string> */
    public array $syncInstalments = [];

    public string $notice = '';

    public string $employmentId = '';

    public string $loan_type_code = '';

    public string $amount = '';

    public string $instalments = '1';

    public string $first_month = '';

    public string $reason = '';

    public string $graceReason = '';

    public string $breakAmount = '';

    public string $breakInstalments = '1';

    public string $breakFirstMonth = '';

    public string $breakLoanTypeCode = '';

    public string $breakReason = '';

    /** @var list<int|string> */
    public array $breakInstalmentIds = [];

    public string $combineAmount = '';

    public string $combineInstalments = '1';

    public string $combineFirstMonth = '';

    public string $combineLoanTypeCode = '';

    public string $combineReference = '';

    public string $combineReason = '';

    /** @var mixed */
    public $combineUpload = null;

    /** @var list<int|string> */
    public array $combineInstalmentIds = [];

    public ?string $formError = null;

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function openCreate(): void
    {
        $this->authorize('loan.manage');
        $this->editingLoanId = null;
        $this->employmentId = '';
        $this->loan_type_code = '';
        $this->amount = '';
        $this->instalments = '1';
        $this->first_month = '';
        $this->reason = '';
        $this->formError = null;
        $this->showForm = true;
    }

    public function openEdit(int $loanId): void
    {
        $this->authorize('loan.manage');
        $loan = Loan::query()->with('loanType')->findOrFail($loanId);

        if ($loan->status !== LoanStatus::PENDING) {
            $this->formError = 'Only a pending loan can be edited.';

            return;
        }

        $this->editingLoanId = $loan->id;
        $this->employmentId = (string) $loan->employment_id;
        $this->loan_type_code = (string) ($loan->loanType?->code ?? '');
        $this->amount = (string) $loan->amount;
        $this->instalments = (string) $loan->instalments;
        $this->first_month = $this->toMonthInput($loan->first_month?->toDateString());
        $this->reason = (string) ($loan->reason ?? '');
        $this->formError = null;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingLoanId = null;
        $this->formError = null;
    }

    public function save(LoanService $loans): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;

        $rules = [
            'loan_type_code' => ['required', 'string'],
            'amount' => ['required', 'string'],
            'instalments' => ['required', 'integer', 'min:1', 'max:60'],
            'first_month' => ['required', 'date_format:Y-m'],
            'reason' => ['nullable', 'string'],
        ];

        if ($this->editingLoanId === null) {
            $rules['employmentId'] = ['required', 'integer'];
        }

        $this->validate($rules);
        $firstMonth = $this->fromMonthInput($this->first_month);

        try {
            if ($this->editingLoanId !== null) {
                $loans->updatePending(Loan::query()->findOrFail($this->editingLoanId), [
                    'loan_type_code' => $this->loan_type_code,
                    'amount' => $this->amount,
                    'instalments' => (int) $this->instalments,
                    'first_month' => $firstMonth,
                    'reason' => $this->reason !== '' ? $this->reason : null,
                ], auth()->user());
            } else {
                $loans->request(Employment::query()->findOrFail((int) $this->employmentId), [
                    'loan_type_code' => $this->loan_type_code,
                    'amount' => $this->amount,
                    'instalments' => (int) $this->instalments,
                    'first_month' => $firstMonth,
                    'reason' => $this->reason !== '' ? $this->reason : null,
                ], auth()->user());
            }
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeForm();
    }

    public function openSchedule(int $loanId): void
    {
        PageAccess::authorizeAny(['payroll.view', 'loan.manage']);
        Loan::query()->findOrFail($loanId);
        $this->scheduleLoanId = $loanId;
        $this->showGraceReason = false;
        $this->graceInstalmentId = null;
        $this->graceReason = '';
        $this->formError = null;
        $this->showSchedule = true;
    }

    public function closeSchedule(): void
    {
        $this->showSchedule = false;
        $this->scheduleLoanId = null;
        $this->showGraceReason = false;
        $this->graceInstalmentId = null;
        $this->graceReason = '';
        $this->formError = null;
    }

    public function beginGrace(int $instalmentId): void
    {
        $this->authorize('loan.manage');
        $instalment = LoanInstalment::query()->findOrFail($instalmentId);

        if ($instalment->status !== InstalmentStatus::DUE) {
            $this->formError = 'Only a due instalment can take a grace month.';

            return;
        }

        $this->graceInstalmentId = $instalment->id;
        $this->graceReason = '';
        $this->showGraceReason = true;
        $this->formError = null;
    }

    public function cancelGracePrompt(): void
    {
        $this->showGraceReason = false;
        $this->graceInstalmentId = null;
        $this->graceReason = '';
    }

    public function confirmGrace(LoanService $loans): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;

        $this->validate([
            'graceInstalmentId' => ['required', 'integer'],
            'graceReason' => ['required', 'string', 'min:5'],
        ]);

        try {
            $instalment = LoanInstalment::query()->findOrFail((int) $this->graceInstalmentId);
            $loan = Loan::query()->findOrFail($instalment->loan_id);
            $loans->grace(
                $loan,
                $instalment->due_month->toDateString(),
                $this->graceReason,
                auth()->user(),
            );
            $this->scheduleLoanId = $loan->id;
            $this->cancelGracePrompt();
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function cancel(int $loanId, LoanService $loans): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;

        try {
            $loans->cancel(Loan::query()->findOrFail($loanId), auth()->user());
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function openBreak(int $loanId): void
    {
        $this->authorize('loan.manage');
        $loan = Loan::query()->with(['loanType', 'instalmentRows' => fn ($q) => $q->where('status', InstalmentStatus::DUE)->orderBy('due_month')->orderBy('sequence')])->findOrFail($loanId);

        if ($loan->status !== LoanStatus::ACTIVE) {
            $this->formError = 'Only an active loan can be broken.';

            return;
        }

        $due = $loan->instalmentRows;
        if ($due->isEmpty()) {
            $this->formError = 'There are no unpaid instalments to break.';

            return;
        }

        $this->breakLoanId = $loan->id;
        $this->breakInstalmentIds = $due->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->breakAmount = number_format((float) $due->sum('amount'), 2, '.', '');
        $this->breakInstalments = (string) max(1, $due->count());
        $this->breakFirstMonth = now(config('app.timezone'))->format('Y-m');
        $this->breakLoanTypeCode = (string) ($loan->loanType?->code ?? '');
        $this->breakReason = '';
        $this->formError = null;
        $this->showBreakForm = true;
    }

    public function closeBreakForm(): void
    {
        $this->showBreakForm = false;
        $this->breakLoanId = null;
        $this->breakInstalmentIds = [];
        $this->formError = null;
    }

    public function updatedBreakInstalmentIds(): void
    {
        if ($this->breakLoanId === null) {
            return;
        }

        $ids = array_map('intval', $this->breakInstalmentIds);
        $sum = LoanInstalment::query()
            ->where('loan_id', $this->breakLoanId)
            ->where('status', InstalmentStatus::DUE)
            ->whereIn('id', $ids)
            ->sum('amount');

        $this->breakAmount = number_format((float) $sum, 2, '.', '');
        if (count($ids) > 0) {
            $this->breakInstalments = (string) count($ids);
        }
    }

    public function saveBreak(LoanService $loans): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;

        $this->validate([
            'breakLoanId' => ['required', 'integer'],
            'breakAmount' => ['required', 'string'],
            'breakInstalments' => ['required', 'integer', 'min:1', 'max:60'],
            'breakFirstMonth' => ['required', 'date_format:Y-m'],
            'breakLoanTypeCode' => ['required', 'string'],
            'breakInstalmentIds' => ['required', 'array', 'min:1'],
            'breakReason' => ['nullable', 'string'],
        ]);

        try {
            $loans->breakLoan(Loan::query()->findOrFail((int) $this->breakLoanId), [
                'amount' => $this->breakAmount,
                'instalments' => (int) $this->breakInstalments,
                'first_month' => $this->fromMonthInput($this->breakFirstMonth),
                'loan_type_code' => $this->breakLoanTypeCode,
                'instalment_ids' => array_map('intval', $this->breakInstalmentIds),
                'reason' => $this->breakReason !== '' ? $this->breakReason : null,
            ], auth()->user());
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeBreakForm();
    }

    public function openCombine(int $loanId): void
    {
        $this->authorize('loan.manage');
        $loan = Loan::query()->with('loanType')->findOrFail($loanId);

        if ($loan->status !== LoanStatus::ACTIVE) {
            $this->formError = 'Only an active loan can open combine.';

            return;
        }

        $dueRows = LoanInstalment::query()
            ->where('status', InstalmentStatus::DUE)
            ->whereHas('loan', function (Builder $q) use ($loan) {
                $q->where('employment_id', $loan->employment_id)
                    ->where('status', LoanStatus::ACTIVE);
            })
            ->orderBy('loan_id')
            ->orderBy('due_month')
            ->orderBy('sequence')
            ->get();

        if ($dueRows->isEmpty()) {
            $this->formError = 'There are no unpaid instalments to combine.';

            return;
        }

        $this->combineEmploymentId = (int) $loan->employment_id;
        $this->combineInstalmentIds = $dueRows->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->combineAmount = number_format((float) $dueRows->sum('amount'), 2, '.', '');
        $this->combineInstalments = (string) max(1, $dueRows->count());
        $this->combineFirstMonth = now(config('app.timezone'))->format('Y-m');
        $this->combineLoanTypeCode = (string) ($loan->loanType?->code ?? '');
        $this->combineReference = '';
        $this->combineReason = '';
        $this->combineUpload = null;
        $this->formError = null;
        $this->showCombineForm = true;
    }

    public function closeCombineForm(): void
    {
        $this->showCombineForm = false;
        $this->combineEmploymentId = null;
        $this->combineInstalmentIds = [];
        $this->combineUpload = null;
        $this->formError = null;
    }

    public function updatedCombineInstalmentIds(): void
    {
        if ($this->combineEmploymentId === null) {
            return;
        }

        $ids = array_map('intval', $this->combineInstalmentIds);
        $sum = LoanInstalment::query()
            ->whereIn('id', $ids)
            ->where('status', InstalmentStatus::DUE)
            ->whereHas('loan', function (Builder $q) {
                $q->where('employment_id', $this->combineEmploymentId)
                    ->where('status', LoanStatus::ACTIVE);
            })
            ->sum('amount');

        $this->combineAmount = number_format((float) $sum, 2, '.', '');
        if (count($ids) > 0) {
            $this->combineInstalments = (string) count($ids);
        }
    }

    public function saveCombine(LoanService $loans): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;

        $this->validate([
            'combineEmploymentId' => ['required', 'integer'],
            'combineAmount' => ['required', 'string'],
            'combineInstalments' => ['required', 'integer', 'min:1', 'max:60'],
            'combineFirstMonth' => ['required', 'date_format:Y-m'],
            'combineLoanTypeCode' => ['required', 'string'],
            'combineInstalmentIds' => ['required', 'array', 'min:2'],
            'combineReference' => ['nullable', 'string', 'max:50'],
            'combineReason' => ['nullable', 'string', 'max:255'],
            'combineUpload' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $documentPath = null;
        if ($this->combineUpload !== null) {
            $documentPath = $this->combineUpload->store('loan-documents', 'private');
        }

        try {
            $loans->combineLoans(
                Employment::query()->findOrFail((int) $this->combineEmploymentId),
                [
                    'amount' => $this->combineAmount,
                    'instalments' => (int) $this->combineInstalments,
                    'first_month' => $this->fromMonthInput($this->combineFirstMonth),
                    'loan_type_code' => $this->combineLoanTypeCode,
                    'instalment_ids' => array_map('intval', $this->combineInstalmentIds),
                    'reason' => $this->combineReason !== '' ? $this->combineReason : null,
                    'reference' => $this->combineReference !== '' ? $this->combineReference : null,
                    'document_path' => $documentPath,
                ],
                auth()->user(),
            );
        } catch (DomainException $e) {
            if ($documentPath !== null) {
                Storage::disk('private')->delete($documentPath);
            }
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeCombineForm();
    }

    public function openSyncForm(): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;
        $this->resetErrorBag();
        $this->notice = '';
        $this->syncMonth = now(config('app.timezone'))->format('Y-m');
        $this->syncPreview = [];
        $this->selectedSyncKeys = [];
        $this->syncLoanTypeCodes = [];
        $this->syncInstalments = [];
        $this->showSyncForm = true;
    }

    public function closeSyncForm(): void
    {
        $this->showSyncForm = false;
        $this->syncPreview = [];
        $this->selectedSyncKeys = [];
        $this->syncLoanTypeCodes = [];
        $this->syncInstalments = [];
        $this->formError = null;
    }

    public function loadCashierLoans(LoanCashierSyncService $sync): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;
        $this->notice = '';

        $this->validate([
            'syncMonth' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->formError = 'Select a company first.';

            return;
        }

        try {
            $this->syncPreview = $sync->fetch($this->syncMonth, $companyId);
            $this->selectedSyncKeys = [];
            $this->syncLoanTypeCodes = [];
            $this->syncInstalments = [];
            foreach ($this->syncPreview as $index => $row) {
                if (($row['status'] ?? '') === 'new') {
                    $this->selectedSyncKeys[] = (string) $row['key'];
                }
                $this->syncLoanTypeCodes[$index] = '';
                $this->syncInstalments[$index] = '1';
            }
            if ($this->syncPreview === []) {
                $this->notice = 'No cashier loans found for this month.';
            } else {
                $count = count($this->syncPreview);
                $this->notice = $count === 1
                    ? 'Loaded 1 cashier loan successfully.'
                    : 'Loaded '.$count.' cashier loans successfully.';
            }
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
            $this->syncPreview = [];
            $this->selectedSyncKeys = [];
            $this->syncLoanTypeCodes = [];
            $this->syncInstalments = [];
        }
    }

    public function syncSelectedCashierLoans(LoanCashierSyncService $sync): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;
        $this->notice = '';

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->formError = 'Select a company first.';

            return;
        }

        $selected = array_flip(array_map('strval', $this->selectedSyncKeys));
        $rows = [];
        foreach ($this->syncPreview as $index => $row) {
            if (! isset($selected[(string) ($row['key'] ?? '')])) {
                continue;
            }
            $rows[] = $this->syncRowWithInputs($row, $index);
        }

        if ($rows === []) {
            $this->formError = 'Select at least one cashier loan to sync.';

            return;
        }

        $this->applySyncResults($sync, $rows, $companyId);
    }

    public function syncAllCashierLoans(LoanCashierSyncService $sync): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;
        $this->notice = '';

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->formError = 'Select a company first.';

            return;
        }

        if ($this->syncPreview === []) {
            $this->formError = 'Load cashier loans first.';

            return;
        }

        $rows = [];
        foreach ($this->syncPreview as $index => $row) {
            $rows[] = $this->syncRowWithInputs($row, $index);
        }

        $this->applySyncResults($sync, $rows, $companyId);
    }

    public function downloadExcel(): BinaryFileResponse
    {
        PageAccess::authorizeAny(['payroll.view', 'loan.manage']);

        $status = $this->filterStatus !== '' ? strtolower($this->filterStatus) : 'all';

        return Excel::download(new LoansExport($this->filteredLoans()), 'loans-'.$status.'.xlsx');
    }

    /** @return EloquentCollection<int, Loan> */
    private function filteredLoans(): EloquentCollection
    {
        $dueStatus = InstalmentStatus::DUE->value;

        return Loan::query()
            ->select([
                'loans.id',
                'loans.employment_id',
                'loans.loan_type_id',
                'loans.loan_no',
                'loans.amount',
                'loans.instalments',
                'loans.first_month',
                'loans.status',
                'loans.paid_on',
            ])
            ->with([
                'employment:id,company_id,employee_no,person_id',
                'employment.person:id,name_with_initials',
                'loanType:id,code,name',
            ])
            ->withSum([
                'instalmentRows as pending_amount' => fn (Builder $q) => $q->where('status', $dueStatus),
            ], 'amount')
            ->withCount([
                'instalmentRows as pending_instalments' => fn (Builder $q) => $q->where('status', $dueStatus),
            ])
            ->when(trim($this->filterEmployee) !== '', function (Builder $q) {
                $term = '%'.trim($this->filterEmployee).'%';
                $q->whereHas('employment', function (Builder $eq) use ($term) {
                    $eq->where('employee_no', 'like', $term)
                        ->orWhereHas('person', fn (Builder $pq) => $pq->where('name_with_initials', 'like', $term));
                });
            })
            ->when($this->filterStatus === 'OPEN', fn (Builder $q) => $q->whereIn('loans.status', [
                LoanStatus::ACTIVE->value,
                LoanStatus::PENDING->value,
            ]))
            ->when($this->filterStatus === 'ACTIVE', fn (Builder $q) => $q->where('loans.status', LoanStatus::ACTIVE->value))
            ->when($this->filterStatus === 'PENDING', fn (Builder $q) => $q->where('loans.status', LoanStatus::PENDING->value))
            ->when($this->filterStatus === 'PAID', fn (Builder $q) => $q->whereIn('loans.status', [LoanStatus::PAID->value, LoanStatus::SETTLED->value]))
            ->when($this->filterStatus === 'SETTLED', fn (Builder $q) => $q->whereIn('loans.status', [LoanStatus::SETTLED->value, LoanStatus::PAID->value]))
            ->orderByDesc('loans.id')
            ->limit(200)
            ->get();
    }

    public function render(): View
    {
        PageAccess::authorizeAny(['payroll.view', 'loan.manage']);

        $loans = $this->filteredLoans();

        $scheduleRows = collect();
        $scheduleLoan = null;
        if ($this->showSchedule && $this->scheduleLoanId !== null) {
            $scheduleLoan = Loan::query()
                ->select(['id', 'loan_no', 'status', 'amount', 'employment_id'])
                ->with(['employment:id,company_id,employee_no,person_id', 'employment.person:id,name_with_initials'])
                ->find($this->scheduleLoanId);

            $scheduleRows = LoanInstalment::query()
                ->select(['id', 'loan_id', 'sequence', 'due_month', 'amount', 'status', 'note'])
                ->where('loan_id', $this->scheduleLoanId)
                ->orderBy('due_month')
                ->orderBy('sequence')
                ->get();
        }

        $breakDueRows = collect();
        if ($this->showBreakForm && $this->breakLoanId !== null) {
            $breakDueRows = LoanInstalment::query()
                ->select(['id', 'loan_id', 'due_month', 'amount', 'status'])
                ->where('loan_id', $this->breakLoanId)
                ->where('status', $dueStatus)
                ->orderBy('due_month')
                ->orderBy('sequence')
                ->get();
        }

        $combineDueRows = collect();
        $combineEmployeeLabel = '';
        if ($this->showCombineForm && $this->combineEmploymentId !== null) {
            $combineDueRows = LoanInstalment::query()
                ->select(['id', 'loan_id', 'due_month', 'amount', 'status'])
                ->with(['loan:id,loan_no,loan_type_id', 'loan.loanType:id,code,name'])
                ->where('status', $dueStatus)
                ->whereHas('loan', function (Builder $q) {
                    $q->where('employment_id', $this->combineEmploymentId)
                        ->where('status', LoanStatus::ACTIVE->value);
                })
                ->orderBy('loan_id')
                ->orderBy('due_month')
                ->orderBy('sequence')
                ->get();

            $employment = Employment::query()
                ->select(['id', 'employee_no', 'person_id'])
                ->with('person:id,name_with_initials')
                ->find($this->combineEmploymentId);
            $combineEmployeeLabel = trim(($employment?->employee_no ?? '').' — '.($employment?->person?->name_with_initials ?? ''));
        }

        $employments = collect();
        $employeeOptions = [];
        $loanTypes = collect();
        if ($this->showForm || $this->showBreakForm || $this->showCombineForm || $this->showSyncForm) {
            $loanTypes = LoanType::query()->select(['id', 'code', 'name'])->where('is_active', true)->orderBy('code')->get();
        }
        if ($this->showForm && $this->editingLoanId === null) {
            $employments = Employment::query()
                ->select(['id', 'company_id', 'employee_no', 'person_id'])
                ->with('person:id,name_with_initials')
                ->orderBy('employee_no')
                ->get();

            $employeeOptions = $employments->map(fn (Employment $e) => [
                'id' => (string) $e->id,
                'label' => $e->employee_no.' — '.($e->person?->name_with_initials ?? ''),
            ])->values()->all();
        }

        return view('payroll::livewire.loans-index', [
            'loans' => $loans,
            'employeeOptions' => $employeeOptions,
            'loanTypes' => $loanTypes,
            'scheduleLoan' => $scheduleLoan,
            'scheduleRows' => $scheduleRows,
            'breakDueRows' => $breakDueRows,
            'combineDueRows' => $combineDueRows,
            'combineEmployeeLabel' => $combineEmployeeLabel,
            'pending' => LoanStatus::PENDING,
            'approved' => LoanStatus::APPROVED,
            'active' => LoanStatus::ACTIVE,
            'due' => InstalmentStatus::DUE,
            'recovered' => InstalmentStatus::RECOVERED,
            'moved' => InstalmentStatus::MOVED,
            'canManage' => auth()->user()?->can('loan.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Loans',
            'moduleNav' => PayrollNav::items('loans'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function syncRowWithInputs(array $row, int $index): array
    {
        $row['loan_type_code'] = (string) ($this->syncLoanTypeCodes[$index] ?? '');
        $row['instalments'] = (string) ($this->syncInstalments[$index] ?? '');

        return $row;
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function applySyncResults(LoanCashierSyncService $sync, array $rows, int $companyId): void
    {
        $results = $sync->syncAll($rows, $companyId, auth()->user());
        $this->notice = sprintf(
            'Synced %d, skipped %d, failed %d.',
            $results['success_count'],
            $results['skipped_count'],
            $results['failed_count'],
        );

        if ($results['failed_count'] > 0 && isset($results['failed'][0]['error'])) {
            $this->formError = (string) $results['failed'][0]['error'];
        }

        try {
            $this->syncPreview = $sync->fetch($this->syncMonth, $companyId);
            $this->selectedSyncKeys = [];
            $this->syncLoanTypeCodes = [];
            $this->syncInstalments = [];
            foreach ($this->syncPreview as $index => $row) {
                $this->syncLoanTypeCodes[$index] = '';
                $this->syncInstalments[$index] = '1';
            }
        } catch (DomainException) {
            // keep previous preview if reload fails
        }
    }

    private function toMonthInput(?string $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return CarbonImmutable::parse($date)->format('Y-m');
    }

    private function fromMonthInput(string $month): string
    {
        return CarbonImmutable::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
    }
}
