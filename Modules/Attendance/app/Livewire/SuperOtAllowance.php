<?php

namespace Modules\Attendance\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Attendance\Services\SuperOtAllowanceService;
use Modules\Attendance\Support\AttendanceNav;
use Modules\Organisation\Models\Company;

class SuperOtAllowance extends Component
{
    public bool $is_active = false;

    public string $effective_from = '';

    public string $effective_to = '';

    public string $notice = '';

    /** success | info | error */
    public string $noticeTone = 'info';

    public function mount(SuperOtAllowanceService $allowances): void
    {
        $this->authorize('timecard.view');
        CompanyContext::ensureSoleSelected();
        $this->loadCurrent($allowances);
    }

    public function render(): View
    {
        $this->authorize('timecard.view');

        return view('attendance::livewire.super-ot-allowance', [
            'canAdjust' => auth()->user()?->can('attendance.adjust') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Attendance',
            'title' => 'Super OT allowance',
            'moduleNav' => AttendanceNav::items('super-ot-allowance'),
        ]);
    }

    public function save(SuperOtAllowanceService $allowances): void
    {
        $this->authorize('attendance.adjust');

        $company = $this->company();
        if ($company === null) {
            $this->notice = 'Select a company first.';
            $this->noticeTone = 'error';

            return;
        }

        try {
            $allowances->save(
                $company,
                $this->effective_from !== '' ? $this->effective_from : null,
                $this->effective_to !== '' ? $this->effective_to : null,
                $this->is_active,
            );
            $this->notice = 'Super OT allowance saved.';
            $this->noticeTone = 'success';
            $this->loadCurrent($allowances);
        } catch (DomainException $e) {
            $this->notice = $e->getMessage();
            $this->noticeTone = 'error';
        }
    }

    private function loadCurrent(SuperOtAllowanceService $allowances): void
    {
        $company = $this->company();
        if ($company === null) {
            $this->is_active = false;
            $this->effective_from = '';
            $this->effective_to = '';

            return;
        }

        $row = $allowances->forCompany($company);
        $this->is_active = (bool) ($row?->is_active ?? false);
        $this->effective_from = $row?->effective_from?->toDateString() ?? '';
        $this->effective_to = $row?->effective_to?->toDateString() ?? '';
    }

    private function company(): ?Company
    {
        $id = CompanyContext::id();
        if ($id === null) {
            return null;
        }

        return Company::query()->find($id);
    }
}
