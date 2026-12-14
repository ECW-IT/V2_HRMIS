<?php

namespace Modules\CoreHr\Livewire;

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

    public string $approvalEffectiveDate = '';

    public string $approvalReason = '';

    public function mount(Employment $employment): void
    {
        $this->authorize('employee.update');
        abort_if($employment->isResigned(), 403);

        $this->employment = $employment->load(['person', 'employeeCategory', 'staffWorkCategory']);
    }

    /** Open effective date / reason dialog before sending changes for approval. */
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

    public function closeApprovalModal(): void
    {
        $this->showApprovalModal = false;
        $this->approvalEffectiveDate = '';
        $this->approvalReason = '';
        $this->resetErrorBag(['approvalEffectiveDate', 'approvalReason']);
    }

    /** Confirm dialog and ask every mounted edit panel to save for approval. */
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

        return view('corehr::livewire.employee-edit', [
            'employment' => $this->employment,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Employees',
            'title' => 'Edit '.$this->employment->employee_no,
            'moduleNav' => EmployeesNav::items('employees'),
        ]);
    }
}
