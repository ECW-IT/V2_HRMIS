<?php

namespace Modules\CoreHr\Livewire;

use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Support\EmployeesNav;

class EmployeeEdit extends Component
{
    public Employment $employment;

    public string $editSaveMessage = '';

    public string $editSaveError = '';

    public bool $showExitFromFlags = false;

    public string $exitFromFlagsMessage = '';

    public bool $showApprovalModal = false;

    public bool $showApprovalEffectiveDate = true;

    public string $approvalEffectiveYear = '';

    public string $approvalEffectiveMonth = '';

    public string $approvalReason = '';

    /** @var list<array{field: string, label: string, old: string, new: string}> */
    public array $changeRows = [];

    public int $previewExpected = 0;

    public int $previewReceived = 0;

    public bool $previewPending = false;

    /** @var list<string> */
    public array $previewPanels = [];

    public function mount(Employment $employment): void
    {
        $this->authorize('employee.update');
        abort_if($employment->isResigned(), 403);

        $this->employment = $employment->load(['person', 'employeeCategory', 'staffWorkCategory']);
    }

    /** Ask each edit panel for old/new values, then open the confirm popup. */
    public function saveEditForm(): void
    {
        $this->authorize('employee.update');
        $this->editSaveMessage = '';
        $this->editSaveError = '';
        $today = CarbonImmutable::now(config('app.timezone'));
        $this->approvalEffectiveYear = (string) $today->year;
        $this->approvalEffectiveMonth = (string) $today->month;
        $this->approvalReason = '';
        $this->changeRows = [];
        $this->previewReceived = 0;
        $this->previewPanels = $this->editPreviewPanelNames();
        $this->previewExpected = count($this->previewPanels);
        $this->previewPending = true;
        $this->resetErrorBag(['approvalEffectiveYear', 'approvalEffectiveMonth', 'approvalReason']);
        $this->showApprovalModal = true;
        $this->showApprovalEffectiveDate = true;

        if (app()->runningUnitTests()) {
            $this->finishEditPreview();

            return;
        }

        $this->requestAllEditPreviews();
    }

    /** Browser path: panels already returned their old/new rows. */
    public function showCollectedEditPreview(array $changes = []): void
    {
        $this->authorize('employee.update');
        $this->editSaveMessage = '';
        $this->editSaveError = '';
        $today = CarbonImmutable::now(config('app.timezone'));
        $this->approvalEffectiveYear = (string) $today->year;
        $this->approvalEffectiveMonth = (string) $today->month;
        $this->approvalReason = '';
        $this->changeRows = [];
        $this->previewReceived = 0;
        $this->previewPanels = [];
        $this->previewExpected = 0;
        $this->previewPending = true;
        $this->resetErrorBag(['approvalEffectiveYear', 'approvalEffectiveMonth', 'approvalReason']);
        $this->showApprovalModal = true;
        $this->showApprovalEffectiveDate = true;
        $this->appendPreviewRows($changes);
        $this->finishEditPreview();
    }

    /** @param  list<array{field?: string, label?: string, old?: string, new?: string}>  $changes */
    #[On('edit-preview-chunk')]
    public function receiveEditPreview(array $changes = []): void
    {
        $this->appendPreviewRows($changes);
        $this->previewReceived++;

        if ($this->previewReceived < $this->previewExpected) {
            $this->skipRender();

            return;
        }

        $this->finishEditPreview();
    }

    /** @param  list<array{field?: string, label?: string, old?: string, new?: string}>  $changes */
    private function appendPreviewRows(array $changes): void
    {
        foreach ($changes as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            $old = (string) ($row['old'] ?? '—');
            $new = (string) ($row['new'] ?? '—');
            if ($label === '' || $old === $new) {
                continue;
            }
            $this->changeRows[] = [
                'field' => (string) ($row['field'] ?? $label),
                'label' => $label,
                'old' => $old,
                'new' => $new,
            ];
        }
    }

    private function finishEditPreview(): void
    {
        $this->previewPending = false;
        $this->showApprovalEffectiveDate = $this->changeNeedsEffectiveDate();
        $this->showApprovalModal = true;
    }

    private function requestAllEditPreviews(): void
    {
        if ($this->previewPanels === []) {
            $this->finishEditPreview();

            return;
        }

        foreach ($this->previewPanels as $panel) {
            $this->dispatch('collect-edit-preview')->to($panel);
        }

        $this->previewPanels = [];
    }

    /** @return list<string> */
    public function editPreviewPanelNames(): array
    {
        $panels = [
            'corehr.tabs.personal',
            'corehr.tabs.edit-employment-step',
        ];

        if (auth()->user()?->can('compensation.view')) {
            $panels[] = 'payroll.employee-compensation-panel';
        }

        if (auth()->user()?->can('employee.bank.view')) {
            $panels[] = 'corehr.tabs.bank';
        }

        return $panels;
    }

    private function changeNeedsEffectiveDate(): bool
    {
        if ($this->changeRows === []) {
            return true;
        }

        foreach ($this->changeRows as $row) {
            if (($row['field'] ?? '') !== 'staff_work_category_id') {
                return true;
            }
        }

        return false;
    }

    public function closeApprovalModal(): void
    {
        $this->showApprovalModal = false;
        $this->showApprovalEffectiveDate = true;
        $this->approvalEffectiveYear = '';
        $this->approvalEffectiveMonth = '';
        $this->approvalReason = '';
        $this->changeRows = [];
        $this->previewReceived = 0;
        $this->previewExpected = 0;
        $this->previewPending = false;
        $this->previewPanels = [];
        $this->resetErrorBag(['approvalEffectiveYear', 'approvalEffectiveMonth', 'approvalReason']);
    }

    /**
     * Browser path: confirm from the instant modal, without opening the Livewire popup first.
     *
     * @param  list<array{field?: string, label?: string, old?: string, new?: string}>  $changes
     */
    public function confirmCollectedEdit(array $changes, string $reason, string $year, string $month): void
    {
        $this->authorize('employee.update');
        $this->changeRows = [];
        $this->appendPreviewRows($changes);
        $this->approvalReason = $reason;
        $this->approvalEffectiveYear = $year;
        $this->approvalEffectiveMonth = $month;
        $this->showApprovalEffectiveDate = $this->changeNeedsEffectiveDate();
        $this->confirmSaveForApproval();
    }

    /** Yes — send changes for approval. */
    public function confirmSaveForApproval(): void
    {
        $this->authorize('employee.update');

        if ($this->changeRows === []) {
            $this->editSaveError = 'Nothing was changed.';
            $this->closeApprovalModal();

            return;
        }

        $this->showApprovalEffectiveDate = $this->changeNeedsEffectiveDate();
        $rules = [
            'approvalReason' => ['required', 'string', 'max:255'],
        ];
        if ($this->showApprovalEffectiveDate) {
            $rules['approvalEffectiveYear'] = ['required', 'integer', 'min:2000', 'max:2100'];
            $rules['approvalEffectiveMonth'] = ['required', 'integer', 'between:1,12'];
        }

        $this->validate($rules);

        $reason = trim($this->approvalReason);
        $effectiveDate = $this->showApprovalEffectiveDate
            ? CarbonImmutable::create((int) $this->approvalEffectiveYear, (int) $this->approvalEffectiveMonth, 1)->toDateString()
            : '';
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
    public function afterPanelSaved(string $message = ''): void
    {
        if ($message === '') {
            return;
        }

        if ($this->showExitFromFlags) {
            $this->showExitFromFlags = false;
            $this->exitFromFlagsMessage = '';
        }

        $this->employment = $this->employment->fresh(['person', 'employeeCategory', 'staffWorkCategory'])
            ?? $this->employment;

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

    #[On('open-exit-action')]
    public function openExitFromModuleFlags(): void
    {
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

    public function render(): View
    {
        $this->authorize('employee.update');

        $today = CarbonImmutable::now(config('app.timezone'));

        return view('corehr::livewire.employee-edit', [
            'employment' => $this->employment,
            'years' => $this->effectiveYearOptions(),
            'months' => $this->effectiveMonthOptions(),
            'editPreviewPanels' => $this->editPreviewPanelNames(),
            'defaultApprovalYear' => $this->approvalEffectiveYear !== '' ? $this->approvalEffectiveYear : (string) $today->year,
            'defaultApprovalMonth' => $this->approvalEffectiveMonth !== '' ? $this->approvalEffectiveMonth : (string) $today->month,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Employees',
            'title' => 'Edit '.$this->employment->employee_no,
            'moduleNav' => EmployeesNav::items('employees'),
        ]);
    }

    /** @return list<int> */
    private function effectiveYearOptions(): array
    {
        $current = (int) CarbonImmutable::now(config('app.timezone'))->year;
        $hireYear = (int) $this->employment->hire_date->year;
        $selected = (int) $this->approvalEffectiveYear;
        $start = min($hireYear > 0 ? $hireYear : $current, $current);
        $end = $current + 1;

        $years = range($start, $end);
        foreach ([$selected, $hireYear] as $year) {
            if ($year > 0 && ! in_array($year, $years, true)) {
                $years[] = $year;
            }
        }

        rsort($years);

        return array_values($years);
    }

    /** @return array<int, string> */
    private function effectiveMonthOptions(): array
    {
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = CarbonImmutable::create(2000, $month, 1)->format('F');
        }

        return $months;
    }
}
