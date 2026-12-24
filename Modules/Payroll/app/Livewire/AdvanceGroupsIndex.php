<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Illuminate\View\View;
use Livewire\Component;
use Modules\AccessControl\Support\PageAccess;
use Modules\Calendar\Models\PayPeriod;
use Modules\Payroll\Enums\AdvanceGroupStatus;
use Modules\Payroll\Models\SalaryAdvanceGroup;
use Modules\Payroll\Services\AdvanceGroupService;
use Modules\Payroll\Support\PayrollNav;

class AdvanceGroupsIndex extends Component
{
    public bool $showForm = false;

    public string $payPeriodId = '';

    public string $scheduledDate = '';

    public string $name = '';

    public string $percentage = '';

    public string $selectedGroupId = '';

    public ?string $formError = null;

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function openSelected(): mixed
    {
        $this->authorize('advance.manage');
        $this->validate([
            'selectedGroupId' => ['required', 'integer'],
        ]);

        $group = SalaryAdvanceGroup::query()->findOrFail((int) $this->selectedGroupId);

        return $this->redirect(route('payroll.advance-groups.show', $group), navigate: true);
    }

    public function openCreate(): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;
        $this->payPeriodId = '';
        $this->scheduledDate = '';
        $this->name = '';
        $this->percentage = '';
        $this->showForm = true;
    }

    public function updatedPayPeriodId(AdvanceGroupService $groups): void
    {
        $this->refreshSuggestedName($groups);
    }

    public function updatedScheduledDate(AdvanceGroupService $groups): void
    {
        $this->refreshSuggestedName($groups);
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->formError = null;
    }

    public function save(AdvanceGroupService $groups): void
    {
        $this->authorize('advance.manage');
        $this->formError = null;

        $this->validate([
            'payPeriodId' => ['required', 'integer'],
            'scheduledDate' => ['required', 'date'],
            'name' => ['nullable', 'string', 'max:100'],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        try {
            $group = $groups->create(
                PayPeriod::query()->findOrFail((int) $this->payPeriodId),
                $this->scheduledDate,
                auth()->user(),
                $this->name !== '' ? $this->name : null,
                $this->percentage !== '' ? $this->percentage : null,
            );
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->redirect(route('payroll.advance-groups.show', $group), navigate: true);
    }

    public function render(): View
    {
        PageAccess::authorizeAny(['payroll.view', 'advance.manage']);

        $groups = SalaryAdvanceGroup::query()
            ->with(['payPeriod', 'advances'])
            ->orderByDesc('scheduled_date')
            ->orderByDesc('id')
            ->get();

        return view('payroll::livewire.advance-groups-index', [
            'groups' => $groups,
            'periods' => PayPeriod::query()->orderByDesc('start_date')->get(),
            'open' => AdvanceGroupStatus::OPEN,
            'approved' => AdvanceGroupStatus::APPROVED,
            'paid' => AdvanceGroupStatus::PAID,
            'canManage' => auth()->user()?->can('advance.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Advance groups',
            'moduleNav' => PayrollNav::items('advance-groups'),
        ]);
    }

    private function refreshSuggestedName(AdvanceGroupService $groups): void
    {
        if ($this->payPeriodId === '' || $this->scheduledDate === '') {
            return;
        }

        $period = PayPeriod::query()->find((int) $this->payPeriodId);
        if ($period === null) {
            return;
        }

        $this->name = $groups->suggestedName($period, $this->scheduledDate);
    }
}
