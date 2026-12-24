<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use App\Support\UniqueCode;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Payroll\Models\AttendanceAllowanceTier;
use Modules\Payroll\Services\PayRuleService;
use Modules\Payroll\Support\PayrollNav;

class AttendanceTiersIndex extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $base_amount = '';

    public string $per_day_rate = '';

    public string $max_absent_days = '3.00';

    public string $effective_from = '';

    public ?string $formError = null;

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function openCreate(): void
    {
        $this->authorize('payroll.config');
        $this->editingId = null;
        $this->code = '';
        $this->name = '';
        $this->base_amount = '';
        $this->per_day_rate = '';
        $this->max_absent_days = '3.00';
        $this->effective_from = '';
        $this->formError = null;
        $this->showForm = true;
    }

    public function openEdit(int $tierId): void
    {
        $this->authorize('payroll.config');
        $tier = AttendanceAllowanceTier::query()->findOrFail($tierId);

        $this->editingId = $tier->id;
        $this->code = $tier->code;
        $this->name = $tier->name;
        $this->base_amount = (string) $tier->base_amount;
        $this->per_day_rate = (string) $tier->per_day_rate;
        $this->max_absent_days = (string) $tier->max_absent_days;
        $this->effective_from = $tier->effective_from->toDateString();
        $this->formError = null;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->editingId = null;
        $this->showForm = false;
        $this->formError = null;
    }

    public function save(PayRuleService $rules): void
    {
        $this->authorize('payroll.config');
        $this->formError = null;

        if ($this->editingId !== null) {
            $this->validate([
                'name' => ['required', 'string', 'max:100'],
                'base_amount' => ['required', 'numeric', 'min:0'],
                'per_day_rate' => ['required', 'numeric', 'min:0'],
                'max_absent_days' => ['required', 'numeric', 'min:0'],
            ]);

            try {
                $tier = AttendanceAllowanceTier::query()->findOrFail($this->editingId);
                $rules->updateTier(
                    $tier,
                    $this->name,
                    $this->base_amount,
                    $this->per_day_rate,
                    $this->max_absent_days,
                );
            } catch (DomainException $e) {
                $this->formError = $e->getMessage();

                return;
            }

            $this->closeForm();

            return;
        }

        if (trim($this->code) === '') {
            $this->code = UniqueCode::fromName(
                $this->name,
                fn (string $code): bool => AttendanceAllowanceTier::query()->where('code', $code)->exists(),
                10,
                'TIER',
            );
        }

        $this->validate([
            'code' => ['required', 'string', 'max:10'],
            'name' => ['required', 'string', 'max:100'],
            'base_amount' => ['required', 'string'],
            'per_day_rate' => ['required', 'string'],
            'max_absent_days' => ['required', 'string'],
            'effective_from' => ['required', 'date'],
        ]);

        try {
            $rules->setTier(
                strtoupper(trim($this->code)),
                $this->name,
                $this->base_amount,
                $this->per_day_rate,
                $this->effective_from,
                $this->per_day_rate,
                $this->max_absent_days,
            );
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeForm();
    }

    public function render(): View
    {
        $this->authorize('payroll.view');

        return view('payroll::livewire.attendance-tiers-index', [
            'tiers' => AttendanceAllowanceTier::query()->orderBy('code')->orderByDesc('effective_from')->get(),
            'canConfigure' => auth()->user()?->can('payroll.config') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Attendance allowance tiers',
            'moduleNav' => PayrollNav::items('attendance-tiers'),
        ]);
    }
}
