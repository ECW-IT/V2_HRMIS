<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Modules\AccessControl\Support\PageAccess;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Enums\AdvanceGroupStatus;
use Modules\Payroll\Enums\AdvanceStatus;
use Modules\Payroll\Exports\AdvanceGroupExport;
use Modules\Payroll\Exports\AdvanceGroupSignatureExport;
use Modules\Payroll\Exports\AdvanceGroupTemplateExport;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryAdvanceGroup;
use Modules\Payroll\Services\AdvanceGroupService;
use Modules\Payroll\Support\PayrollNav;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdvanceGroupShow extends Component
{
    use WithFileUploads;

    public SalaryAdvanceGroup $group;

    /** @var list<int|string> */
    public array $selectedEmploymentIds = [];

    /** @var list<int|string> */
    public array $selectedAdvanceIds = [];

    public string $paidOn = '';

    public string $paymentReference = '';

    public bool $showPaidForm = false;

    public $upload;

    public ?string $formError = null;

    public string $notice = '';

    /** @var array<int, string> */
    public array $editAmounts = [];

    public ?int $editingAdvanceId = null;

    public ?int $breakdownEmploymentId = null;

    /** @var array{net: string, gross: string, total_deductions: string, lines: list<array{code: string, name: string, kind: string, amount: string}>}|null */
    public ?array $nowEarningBreakdown = null;

    public string $breakdownEmployeeLabel = '';

    public function mount(SalaryAdvanceGroup $group): void
    {
        CompanyContext::ensureSoleSelected();
        $this->authorize('advance.manage');

        $selected = CompanyContext::id();
        if ($selected !== null) {
            abort_unless((int) $group->company_id === $selected, 404);
        } else {
            abort_unless(in_array((int) $group->company_id, CompanyContext::permittedIds(), true), 404);
        }

        $this->group = $group;
        $this->syncEditAmounts();
    }

    public function addSelected(AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $this->notice = '';

        try {
            $groups->addEmployees(
                $this->group->fresh(),
                array_map('intval', $this->selectedEmploymentIds),
                auth()->user(),
            );
            $this->selectedEmploymentIds = [];
            $this->group = $this->group->fresh();
            $this->syncEditAmounts();
            $this->notice = 'Employees added.';
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function toggleAllEmployments(): void
    {
        $this->authorize('advance.manage');

        $availableIds = $this->availableEmploymentIds();
        $selected = array_map('intval', $this->selectedEmploymentIds);
        $allSelected = $availableIds !== []
            && count(array_intersect($selected, $availableIds)) === count($availableIds);
        $this->selectedEmploymentIds = $allSelected ? [] : $availableIds;
    }

    public function toggleAllAdvances(): void
    {
        $this->authorize('advance.manage');

        $ids = $this->group->advances
            ->filter(fn (SalaryAdvance $a) => $a->status !== AdvanceStatus::CANCELLED)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
        $selected = array_map('intval', $this->selectedAdvanceIds);
        $allSelected = $ids !== []
            && count(array_intersect($selected, $ids)) === count($ids);
        $this->selectedAdvanceIds = $allSelected ? [] : $ids;
    }

    public function editAmount(int $advanceId): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $advance = SalaryAdvance::query()->findOrFail($advanceId);
        abort_unless((int) $advance->advance_group_id === (int) $this->group->id, 404);
        $this->editingAdvanceId = $advanceId;
        $value = $this->group->status === AdvanceGroupStatus::REVIEW
            ? (string) ($advance->approved_amount ?? $advance->amount)
            : (string) $advance->amount;
        $this->editAmounts[$advanceId] = $value;
    }

    public function cancelEditAmount(): void
    {
        $this->editingAdvanceId = null;
        $this->syncEditAmounts();
        $this->resetErrorBag();
    }

    public function saveAmount(int $advanceId, AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;

        $amount = $this->editAmounts[$advanceId] ?? '';
        $this->validate([
            "editAmounts.{$advanceId}" => ['required', 'string'],
        ]);

        try {
            $groups->updateAmount(
                SalaryAdvance::query()->findOrFail($advanceId),
                (string) $amount,
                auth()->user(),
            );
            $this->group = $this->group->fresh();
            $this->editingAdvanceId = null;
            $this->syncEditAmounts();
            $this->notice = 'Amount updated.';
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function import(AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $this->notice = '';

        $this->validate([
            'upload' => ['required', 'file', 'mimes:xlsx,xls,csv'],
        ]);

        try {
            // Livewire temp upload path (same pattern as other Payroll/CoreHr imports).
            $path = $this->upload->getRealPath();
            if ($path === false || $path === '' || ! is_readable($path)) {
                throw new DomainException('The uploaded file could not be read. Choose the file again, wait for upload to finish, then Import.');
            }

            $result = $groups->importExcel($this->group->fresh(), $path, auth()->user());
            if ($result['errors'] !== []) {
                $first = array_key_first($result['errors']);
                $this->formError = 'Row '.$first.': '.$result['errors'][$first];

                return;
            }
            $this->upload = null;
            $this->selectedEmploymentIds = [];
            $this->selectedAdvanceIds = [];
            $this->group = $this->group->fresh(['advances.employment.person']);
            $this->syncEditAmounts();
            $this->notice = "Imported {$result['added']} added, {$result['updated']} updated.";
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function requestApproval(AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;

        try {
            $this->group = $groups->requestApproval($this->group->fresh(), auth()->user());
            $this->syncEditAmounts();
            $this->notice = 'Approved amounts filled from request amounts. Edit if needed, then click Approve.';
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function submitForApproval(AdvanceGroupService $groups): mixed
    {
        $this->authorize('advance.manage');
        $this->formError = null;

        try {
            $this->group = $groups->submitForApproval($this->group->fresh(), auth()->user());
            $this->syncEditAmounts();

            return $this->redirect(route('approvals.index'), navigate: true);
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }

        return null;
    }

    /**
     * Applied when My Approvals accepts the group (not a page toolbar action).
     */
    public function approve(AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;

        try {
            $this->group = $groups->approve($this->group->fresh(), auth()->user());
            $this->syncEditAmounts();
            $this->notice = 'Group approved. Ready for payroll paid.';
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function openPaidForm(): void
    {
        $this->authorize('advance.pay');
        $this->formError = null;
        $this->paidOn = $this->paidOn !== '' ? $this->paidOn : now(config('app.timezone'))->toDateString();
        $this->showPaidForm = true;
    }

    public function closePaidForm(): void
    {
        $this->showPaidForm = false;
        $this->resetValidation(['paidOn']);
    }

    public function markPaid(AdvanceGroupService $groups): void
    {
        $this->authorize('advance.pay');
        $this->formError = null;

        $this->validate([
            'paidOn' => ['required', 'date'],
        ]);

        try {
            $this->group = $groups->markPaid(
                $this->group->fresh(),
                $this->paidOn,
                $this->paymentReference !== '' ? $this->paymentReference : null,
                auth()->user(),
            );
            $this->showPaidForm = false;
            $this->paymentReference = '';
            $this->syncEditAmounts();
            $this->notice = 'Group marked paid.';
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function cancel(AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;

        try {
            $this->group = $groups->cancel($this->group->fresh(), auth()->user());
            $this->selectedEmploymentIds = [];
            $this->selectedAdvanceIds = [];
            $this->editingAdvanceId = null;
            $this->syncEditAmounts();
            $this->notice = 'Group reset to step 1. Import employees again.';
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function openNowEarning(int $employmentId, AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;

        $employment = Employment::query()->with('person')->findOrFail($employmentId);
        abort_unless((int) $employment->company_id === (int) $this->group->company_id, 404);

        $this->breakdownEmploymentId = $employmentId;
        $this->breakdownEmployeeLabel = trim(
            ($employment->employee_no ?? '').' — '.($employment->person?->name_with_initials ?? ''),
        );
        $this->nowEarningBreakdown = $groups->nowEarningBreakdown($this->group->fresh(), $employment);
    }

    public function closeNowEarning(): void
    {
        $this->breakdownEmploymentId = null;
        $this->nowEarningBreakdown = null;
        $this->breakdownEmployeeLabel = '';
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        PageAccess::authorizeAny(['payroll.view', 'advance.manage']);

        return Excel::download(
            new AdvanceGroupTemplateExport($this->group),
            'advance-group-template-'.$this->group->code.'.xlsx',
        );
    }

    public function downloadExcel(AdvanceGroupService $groups): BinaryFileResponse
    {
        PageAccess::authorizeAny(['payroll.view', 'advance.manage']);
        $lines = $groups->linesWithFixtures($this->group->fresh());

        return Excel::download(
            new AdvanceGroupExport(array_map(static fn (array $line): array => [
                'employee_no' => $line['employee_no'],
                'employee_name' => $line['employee_name'],
                'amount' => $line['amount'],
                'last_month_gross' => $line['last_month_gross'],
                'net_salary' => $line['net_salary'],
                'now_earning' => $line['now_earning'],
                'suggest' => $line['suggest'],
            ], $lines)),
            'advance-group-'.$this->group->code.'.xlsx',
        );
    }

    public function downloadSignature(AdvanceGroupService $groups): BinaryFileResponse
    {
        PageAccess::authorizeAny(['payroll.view', 'advance.manage']);
        $lines = $groups->linesWithFixtures($this->group->fresh());

        return Excel::download(
            new AdvanceGroupSignatureExport(array_map(static fn (array $line): array => [
                'employee_name' => $line['employee_name'],
                'employee_no' => $line['employee_no'],
                'amount' => $line['payable_amount'],
            ], $lines)),
            'advance-group-signature-'.$this->group->code.'.xlsx',
        );
    }

    public function downloadDetailPdf(AdvanceGroupService $groups): StreamedResponse
    {
        PageAccess::authorizeAny(['payroll.view', 'advance.manage']);
        $group = $this->group->fresh(['payPeriod']);
        $lines = $groups->linesWithFixtures($group);
        $pdf = Pdf::loadView('payroll::pdf.advance-group-detail', [
            'group' => $group,
            'lines' => $lines,
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(
            static fn () => print ($pdf->output()),
            'advance-group-'.$group->code.'.pdf',
        );
    }

    public function downloadSignaturePdf(AdvanceGroupService $groups): StreamedResponse
    {
        PageAccess::authorizeAny(['payroll.view', 'advance.manage']);
        abort_unless(in_array($this->group->status, [
            AdvanceGroupStatus::APPROVED,
            AdvanceGroupStatus::PAID,
        ], true), 403);

        $group = $this->group->fresh(['payPeriod']);
        $lines = $groups->linesWithFixtures($group);
        $pdf = Pdf::loadView('payroll::pdf.advance-group-signature', [
            'group' => $group,
            'lines' => $lines,
        ])->setPaper('a4', 'portrait');

        return response()->streamDownload(
            static fn () => print ($pdf->output()),
            'advance-group-signature-'.$group->code.'.pdf',
        );
    }

    public function render(AdvanceGroupService $groups): View
    {
        PageAccess::authorizeAny(['payroll.view', 'advance.manage']);
        $this->group->load(['payPeriod', 'advances.employment.person']);

        $employments = $this->availableEmployments();

        $status = $this->group->status;
        $isOpen = $status === AdvanceGroupStatus::OPEN;
        $approvalPending = $status === AdvanceGroupStatus::PENDING_APPROVAL;
        $isReview = $status === AdvanceGroupStatus::REVIEW;
        $isApproved = $status === AdvanceGroupStatus::APPROVED;
        $isPaid = $status === AdvanceGroupStatus::PAID;
        $employmentIds = $employments->pluck('id')->map(fn ($id) => (int) $id)->all();
        $selectedInts = array_map('intval', $this->selectedEmploymentIds);
        $allEmploymentsSelected = $employmentIds !== []
            && count(array_intersect($selectedInts, $employmentIds)) === count($employmentIds);

        $workflowStep = match ($status) {
            AdvanceGroupStatus::OPEN => 1,
            AdvanceGroupStatus::REVIEW => 3,
            AdvanceGroupStatus::PENDING_APPROVAL => 4,
            AdvanceGroupStatus::APPROVED => 5,
            AdvanceGroupStatus::PAID => 5,
            default => 0,
        };

        $lines = $groups->linesWithFixtures($this->group);
        $hasEmployees = $lines !== [];
        $advanceIds = array_map(
            static fn (array $line): int => (int) $line['advance']->id,
            $lines,
        );
        $selectedAdvanceInts = array_map('intval', $this->selectedAdvanceIds);
        $allAdvancesSelected = $advanceIds !== []
            && count(array_intersect($selectedAdvanceInts, $advanceIds)) === count($advanceIds);

        return view('payroll::livewire.advance-group-show', [
            'lines' => $lines,
            'hasEmployees' => $hasEmployees,
            'allAdvancesSelected' => $allAdvancesSelected,
            'employments' => $employments,
            'allEmploymentsSelected' => $allEmploymentsSelected,
            'canPay' => (auth()->user()?->can('advance.pay') ?? false),
            'isOpen' => $isOpen,
            'canEditEmployees' => $isOpen && (auth()->user()?->can('advance.manage') ?? false),
            'approvalPending' => $approvalPending,
            'isReview' => $isReview,
            'canRequestApproval' => $isOpen && $hasEmployees && (auth()->user()?->can('advance.manage') ?? false),
            'canSubmitForApproval' => $isReview && (auth()->user()?->can('advance.manage') ?? false),
            'canCancelAndRestart' => (auth()->user()?->can('advance.manage') ?? false) && in_array($status, [
                AdvanceGroupStatus::OPEN,
                AdvanceGroupStatus::PENDING_APPROVAL,
                AdvanceGroupStatus::REVIEW,
                AdvanceGroupStatus::APPROVED,
            ], true),
            'canDownloadDetailPdf' => $approvalPending || $isReview || $isApproved || $isPaid,
            'canDownloadSignaturePdf' => $isApproved || $isPaid,
            'isApproved' => $isApproved,
            'isPaid' => $isPaid,
            'workflowStep' => $workflowStep,
            'pending' => AdvanceStatus::PENDING,
            'approved' => AdvanceStatus::APPROVED,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Advance group',
            'moduleNav' => PayrollNav::items('advance-groups'),
        ]);
    }

    private function syncEditAmounts(): void
    {
        $this->editAmounts = [];
        foreach ($this->group->advances as $advance) {
            $this->editAmounts[$advance->id] = $this->group->status === AdvanceGroupStatus::REVIEW
                ? (string) ($advance->approved_amount ?? $advance->amount)
                : (string) $advance->amount;
        }
    }

    /** @return list<int> */
    private function availableEmploymentIds(): array
    {
        return $this->availableEmployments()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return Collection<int, Employment> */
    private function availableEmployments()
    {
        $this->group->loadMissing('advances');
        $inGroup = $this->group->advances
            ->filter(fn (SalaryAdvance $a) => $a->status !== AdvanceStatus::CANCELLED)
            ->pluck('employment_id')
            ->all();

        return Employment::query()
            ->where('company_id', $this->group->company_id)
            ->where('status', EmploymentStatus::ACTIVE)
            ->where('payroll_active', true)
            ->when($inGroup !== [], fn ($q) => $q->whereNotIn('id', $inGroup))
            ->with('person')
            ->orderBy('employee_no')
            ->get();
    }
}
