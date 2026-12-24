<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;
use Modules\AccessControl\Support\PageAccess;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Enums\AdvanceGroupStatus;
use Modules\Payroll\Enums\AdvanceStatus;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryAdvanceGroup;
use Modules\Payroll\Services\AdvanceCashierSyncService;
use Modules\Payroll\Services\AdvanceGroupService;
use Modules\Payroll\Services\AdvanceService;
use Modules\Payroll\Support\PayrollNav;

class SalaryAdvancesIndex extends Component
{
    public bool $showForm = false;

    public bool $showPaidForm = false;

    public bool $showConvertForm = false;

    public bool $showSyncForm = false;

    public ?int $convertingAdvanceId = null;

    public string $filterPayPeriodId = '';

    public string $filterEmployee = '';

    public string $syncMonth = '';

    /** @var list<array<string, mixed>> */
    public array $syncPreview = [];

    /** @var list<string> */
    public array $selectedSyncKeys = [];

    public string $advanceType = 'casual';

    public string $requestDate = '';

    public string $formPayPeriodId = '';

    public string $advanceGroupId = '';

    public string $casualDate = '';

    public string $employmentId = '';

    public string $amount = '';

    public string $reason = '';

    public string $paidOn = '';

    public string $paymentReference = '';

    public string $convertInstalments = '';

    public string $convertFirstMonth = '';

    /** @var list<int|string> */
    public array $selectedAdvanceIds = [];

    public ?string $formError = null;

    public string $notice = '';

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function mount(): void
    {
        $this->filterPayPeriodId = $this->currentPayPeriodId();
    }

    public function openCreate(): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $this->resetErrorBag();
        $today = now(config('app.timezone'))->toDateString();
        $this->advanceType = 'casual';
        $this->requestDate = $today;
        $this->casualDate = $today;
        $this->formPayPeriodId = $this->filterPayPeriodId;
        $this->advanceGroupId = '';
        $this->employmentId = '';
        $this->amount = '';
        $this->reason = '';
        $this->notice = '';
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->formError = null;
        $this->resetErrorBag();
    }

    public function selectGroup(int $groupId): void
    {
        $this->authorize('advance.manage');
        $this->advanceGroupId = (string) $groupId;
        $this->formError = null;
    }

    public function updatedAdvanceType(string $value): void
    {
        $this->formError = null;
        $this->advanceGroupId = '';
        if ($value === 'casual' && $this->casualDate === '') {
            $this->casualDate = $this->requestDate !== ''
                ? $this->requestDate
                : now(config('app.timezone'))->toDateString();
        }
    }

    public function updatedFormPayPeriodId(): void
    {
        $this->advanceGroupId = '';
    }

    public function updatedFilterPayPeriodId(): void
    {
        $this->selectedAdvanceIds = [];
    }

    public function updatedFilterEmployee(): void
    {
        $this->selectedAdvanceIds = [];
    }

    public function toggleAllAdvances(): void
    {
        $this->authorize('advance.manage');
        $ids = $this->selectableAdvanceIds();
        $selected = array_map('intval', $this->selectedAdvanceIds);
        $allSelected = $ids !== []
            && count(array_intersect($selected, $ids)) === count($ids);
        $this->selectedAdvanceIds = $allSelected ? [] : array_map('strval', $ids);
    }

    public function openPaidForm(): void
    {
        $this->authorize('advance.pay');
        $this->formError = null;
        $this->resetErrorBag();
        $this->notice = '';

        if ($this->selectedPayableAdvanceIds() === []) {
            $this->formError = 'Select at least one pending or approved advance to mark paid.';

            return;
        }

        $today = now(config('app.timezone'))->toDateString();
        $this->paidOn = $this->paidOn !== '' ? $this->paidOn : $today;
        $this->showPaidForm = true;
    }

    public function closePaidForm(): void
    {
        $this->showPaidForm = false;
        $this->formError = null;
        $this->resetValidation(['paidOn', 'convertInstalments', 'convertFirstMonth']);
    }

    public function openSyncForm(): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $this->resetErrorBag();
        $this->notice = '';
        $this->syncMonth = now(config('app.timezone'))->format('Y-m');
        $this->syncPreview = [];
        $this->selectedSyncKeys = [];
        $this->showSyncForm = true;
    }

    public function closeSyncForm(): void
    {
        $this->showSyncForm = false;
        $this->syncPreview = [];
        $this->selectedSyncKeys = [];
        $this->formError = null;
    }

    public function loadCashierAdvances(AdvanceCashierSyncService $sync): void
    {
        $this->authorize('advance.manage');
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
            $this->selectedSyncKeys = collect($this->syncPreview)
                ->filter(fn (array $row) => ($row['status'] ?? '') === 'new')
                ->pluck('key')
                ->map(fn ($k) => (string) $k)
                ->values()
                ->all();
            if ($this->syncPreview === []) {
                $this->notice = 'No cashier advances found for this month.';
            } else {
                $count = count($this->syncPreview);
                $this->notice = $count === 1
                    ? 'Loaded 1 cashier advance successfully.'
                    : 'Loaded '.$count.' cashier advances successfully.';
            }
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
            $this->syncPreview = [];
            $this->selectedSyncKeys = [];
        }
    }

    public function syncSelectedCashierAdvances(AdvanceCashierSyncService $sync): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $this->notice = '';

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->formError = 'Select a company first.';

            return;
        }

        $selected = array_flip(array_map('strval', $this->selectedSyncKeys));
        $rows = array_values(array_filter(
            $this->syncPreview,
            fn (array $row) => isset($selected[(string) ($row['key'] ?? '')]),
        ));

        if ($rows === []) {
            $this->formError = 'Select at least one cashier advance to sync.';

            return;
        }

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
        } catch (DomainException) {
            // keep previous preview if reload fails
        }
    }

    public function syncAllCashierAdvances(AdvanceCashierSyncService $sync): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $this->notice = '';

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            $this->formError = 'Select a company first.';

            return;
        }

        if ($this->syncPreview === []) {
            $this->formError = 'Load cashier advances first.';

            return;
        }

        $results = $sync->syncAll($this->syncPreview, $companyId, auth()->user());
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
        } catch (DomainException) {
            // keep previous preview if reload fails
        }
    }

    public function save(AdvanceService $advances, AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $this->notice = '';

        if ($this->advanceType === 'group') {
            $this->validate([
                'formPayPeriodId' => ['required', 'integer'],
                'advanceGroupId' => ['required', 'integer'],
                'employmentId' => ['required', 'integer'],
                'amount' => ['required', 'string'],
            ]);

            try {
                $group = SalaryAdvanceGroup::query()->findOrFail((int) $this->advanceGroupId);
                abort_unless(
                    in_array((int) $group->company_id, CompanyContext::permittedIds(), true),
                    404,
                );

                $groups->addEmployeeWithAmount(
                    $group->fresh(),
                    Employment::query()->findOrFail((int) $this->employmentId),
                    $this->amount,
                    auth()->user(),
                );
            } catch (DomainException $e) {
                $this->formError = $e->getMessage();

                return;
            }

            $this->closeForm();
            $this->notice = 'Employee added to the advance group.';

            return;
        }

        $this->validate([
            'requestDate' => ['required', 'date'],
            'formPayPeriodId' => ['required', 'integer'],
            'casualDate' => ['required', 'date'],
            'employmentId' => ['required', 'integer'],
            'amount' => ['required', 'string'],
            'reason' => ['nullable', 'string'],
        ]);

        try {
            $advances->request(
                Employment::query()->findOrFail((int) $this->employmentId),
                PayPeriod::query()->findOrFail((int) $this->formPayPeriodId),
                $this->amount,
                $this->reason !== '' ? $this->reason : null,
                auth()->user(),
                $this->casualDate !== '' ? $this->casualDate : $this->requestDate,
            );
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeForm();
        $this->notice = 'Casual advance saved.';
    }

    public function confirmPaid(AdvanceService $advances): void
    {
        $this->authorize('advance.pay');
        $this->formError = null;
        $this->notice = '';

        $ids = $this->selectedPayableAdvanceIds();
        if ($ids === []) {
            $this->formError = 'Select at least one pending or approved advance to mark paid.';

            return;
        }

        $rules = [
            'paidOn' => ['required', 'date'],
            'paymentReference' => ['nullable', 'string'],
        ];

        $convert = trim($this->convertInstalments) !== '' && trim($this->convertFirstMonth) !== '';
        if (trim($this->convertInstalments) !== '' || trim($this->convertFirstMonth) !== '') {
            $rules['convertInstalments'] = ['required', 'integer', 'min:1', 'max:60'];
            $rules['convertFirstMonth'] = ['required', 'date'];
            $convert = true;
        }

        $this->validate($rules);

        $canConvert = auth()->user()?->can('loan.manage') ?? false;
        if ($convert && ! $canConvert) {
            $this->formError = 'You do not have permission to convert advances to loans.';

            return;
        }

        $paidCount = 0;
        $convertedCount = 0;

        try {
            foreach ($ids as $advanceId) {
                $advance = SalaryAdvance::query()->findOrFail($advanceId);

                if ($advance->status === AdvanceStatus::PENDING) {
                    $advances->markApproved(
                        $advance,
                        (int) ($advance->approval_request_id ?? $advance->id),
                    );
                    $advance = $advance->fresh();
                }

                $paid = $advances->markPaid(
                    $advance,
                    $this->paidOn,
                    $this->paymentReference !== '' ? $this->paymentReference : null,
                    auth()->user(),
                );
                $paidCount++;

                if ($convert) {
                    $advances->convertToLoan(
                        $paid,
                        (int) $this->convertInstalments,
                        $this->convertFirstMonth,
                        auth()->user(),
                    );
                    $convertedCount++;
                }
            }
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->selectedAdvanceIds = [];
        $this->showPaidForm = false;
        $this->paymentReference = '';
        $this->notice = $convertedCount > 0
            ? "Marked {$paidCount} advance(s) paid and converted to loan."
            : "Marked {$paidCount} advance(s) paid.";
    }

    public function cancel(int $advanceId, AdvanceService $advances): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;

        try {
            $advances->cancel(SalaryAdvance::query()->findOrFail($advanceId), auth()->user());
            $this->selectedAdvanceIds = array_values(array_filter(
                $this->selectedAdvanceIds,
                fn ($id) => (int) $id !== $advanceId,
            ));
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function openConvertForm(int $advanceId): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;
        $this->resetErrorBag();
        $this->notice = '';
        $this->convertingAdvanceId = $advanceId;
        if ($this->convertInstalments === '') {
            $this->convertInstalments = '1';
        }
        if ($this->convertFirstMonth === '') {
            $this->convertFirstMonth = now(config('app.timezone'))->startOfMonth()->addMonth()->toDateString();
        }
        $this->showConvertForm = true;
    }

    public function closeConvertForm(): void
    {
        $this->showConvertForm = false;
        $this->convertingAdvanceId = null;
        $this->formError = null;
        $this->resetValidation(['convertInstalments', 'convertFirstMonth']);
    }

    public function convertToLoan(AdvanceService $advances, ?int $advanceId = null): void
    {
        $this->authorize('loan.manage');
        $this->formError = null;
        $this->notice = '';

        $id = $advanceId ?? $this->convertingAdvanceId;
        if ($id === null) {
            $this->formError = 'Select an advance to convert.';

            return;
        }

        $this->validate([
            'convertInstalments' => ['required', 'integer', 'min:1', 'max:60'],
            'convertFirstMonth' => ['required', 'date'],
        ]);

        try {
            $advances->convertToLoan(
                SalaryAdvance::query()->findOrFail($id),
                (int) $this->convertInstalments,
                $this->convertFirstMonth,
                auth()->user(),
            );
            $this->showConvertForm = false;
            $this->convertingAdvanceId = null;
            $this->notice = 'Advance converted to loan.';
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function render(): View
    {
        PageAccess::authorizeAny(['payroll.view', 'advance.manage']);

        $companyId = CompanyContext::id();
        $companyIds = $companyId !== null ? [$companyId] : CompanyContext::permittedIds();

        $rows = SalaryAdvance::query()
            ->with(['employment.person', 'payPeriod'])
            ->whereIn('company_id', $companyIds)
            ->orderByDesc('id');
        if ($this->filterPayPeriodId !== '') {
            $rows->where('pay_period_id', (int) $this->filterPayPeriodId);
        }
        if (trim($this->filterEmployee) !== '') {
            $term = '%'.trim($this->filterEmployee).'%';
            $rows->whereHas('employment', function ($q) use ($term): void {
                $q->where('employee_no', 'like', $term)
                    ->orWhereHas('person', function ($pq) use ($term): void {
                        $pq->where('name_with_initials', 'like', $term)
                            ->orWhere('full_name', 'like', $term);
                    });
            });
        }

        $advances = $rows->get();
        $selectableIds = $advances
            ->filter(fn (SalaryAdvance $a) => in_array($a->status, [AdvanceStatus::PENDING, AdvanceStatus::APPROVED], true))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $selectedInts = array_map('intval', $this->selectedAdvanceIds);
        $allAdvancesSelected = $selectableIds !== []
            && count(array_intersect($selectedInts, $selectableIds)) === count($selectableIds);

        $periods = PayPeriod::query()
            ->whereIn('company_id', $companyIds)
            ->orderByDesc('start_date')
            ->get();

        $employments = Employment::query()
            ->whereIn('company_id', $companyIds)
            ->where('status', EmploymentStatus::ACTIVE)
            ->where('payroll_active', true)
            ->with('person')
            ->orderBy('employee_no')
            ->get();

        $employeeOptions = $employments->map(fn (Employment $e) => [
            'id' => $e->id,
            'label' => trim($e->employee_no.' — '.($e->person?->name_with_initials ?? '')),
        ])->values()->all();

        // Open groups that are not mid-approval. Names match the Advance groups list.
        $groupsQuery = SalaryAdvanceGroup::query()
            ->with(['payPeriod', 'advances'])
            ->whereIn('company_id', $companyIds)
            ->where('status', AdvanceGroupStatus::OPEN)
            ->where(function ($q): void {
                $q->whereNull('approval_request_id')
                    ->orWhereDoesntHave('approvalRequest', function ($aq): void {
                        $aq->where('status', 'PENDING');
                    });
            })
            ->orderByDesc('scheduled_date')
            ->orderByDesc('id');
        if ($this->formPayPeriodId !== '') {
            $groupsQuery->where('pay_period_id', (int) $this->formPayPeriodId);
        }
        $groups = $groupsQuery->get();

        return view('payroll::livewire.salary-advances-index', [
            'advances' => $advances,
            'periods' => $periods,
            'employeeOptions' => $employeeOptions,
            'advanceGroups' => $groups,
            'allAdvancesSelected' => $allAdvancesSelected,
            'canManage' => auth()->user()?->can('advance.manage') ?? false,
            'canPay' => auth()->user()?->can('advance.pay') ?? false,
            'canConvert' => (auth()->user()?->can('advance.manage') ?? false) && (auth()->user()?->can('loan.manage') ?? false),
            'pending' => AdvanceStatus::PENDING,
            'approved' => AdvanceStatus::APPROVED,
            'paid' => AdvanceStatus::PAID,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Salary advances',
            'moduleNav' => PayrollNav::items('advances'),
        ]);
    }

    private function currentPayPeriodId(): string
    {
        $companyId = CompanyContext::id();
        $companyIds = $companyId !== null ? [$companyId] : CompanyContext::permittedIds();
        if ($companyIds === []) {
            return '';
        }

        $now = now(config('app.timezone'));
        $period = PayPeriod::query()
            ->whereIn('company_id', $companyIds)
            ->where('year', (int) $now->year)
            ->where('month', (int) $now->month)
            ->orderBy('id')
            ->first();

        return $period !== null ? (string) $period->id : '';
    }

    /** @return list<int> */
    private function selectableAdvanceIds(): array
    {
        return $this->filteredAdvances()
            ->filter(fn (SalaryAdvance $a) => in_array($a->status, [AdvanceStatus::PENDING, AdvanceStatus::APPROVED], true))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /** @return list<int> */
    private function selectedPayableAdvanceIds(): array
    {
        $selected = array_map('intval', $this->selectedAdvanceIds);
        if ($selected === []) {
            return [];
        }

        return SalaryAdvance::query()
            ->whereIn('id', $selected)
            ->whereIn('status', [AdvanceStatus::PENDING, AdvanceStatus::APPROVED])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return Collection<int, SalaryAdvance> */
    private function filteredAdvances()
    {
        $companyId = CompanyContext::id();
        $companyIds = $companyId !== null ? [$companyId] : CompanyContext::permittedIds();

        $rows = SalaryAdvance::query()
            ->whereIn('company_id', $companyIds)
            ->orderByDesc('id');
        if ($this->filterPayPeriodId !== '') {
            $rows->where('pay_period_id', (int) $this->filterPayPeriodId);
        }
        if (trim($this->filterEmployee) !== '') {
            $term = '%'.trim($this->filterEmployee).'%';
            $rows->whereHas('employment', function ($q) use ($term): void {
                $q->where('employee_no', 'like', $term)
                    ->orWhereHas('person', function ($pq) use ($term): void {
                        $pq->where('name_with_initials', 'like', $term)
                            ->orWhere('full_name', 'like', $term);
                    });
            });
        }

        return $rows->get();
    }
}
