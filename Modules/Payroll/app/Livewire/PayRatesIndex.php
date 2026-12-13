<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\PayRateStatus;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRate;
use Modules\Payroll\Services\PayRateService;
use Modules\Payroll\Support\PayrollNav;

class PayRatesIndex extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $pay_component_id = '';

    public string $amount = '';

    public string $effective_from = '';

    public string $effective_to = '';

    public string $status = 'ACTIVE';

    public string $remark = '';

    public string $filterStatus = 'ACTIVE';

    public ?string $formError = null;

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function openCreate(): void
    {
        $this->authorize('compensation.manage');
        $this->editingId = null;
        $this->pay_component_id = '';
        $this->amount = '';
        $this->effective_from = now(config('app.timezone'))->format('Y-m');
        $this->effective_to = '';
        $this->status = PayRateStatus::ACTIVE->value;
        $this->remark = '';
        $this->formError = null;
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $this->authorize('compensation.manage');
        $rate = PayRate::query()->findOrFail($id);
        $this->editingId = $rate->id;
        $this->pay_component_id = (string) $rate->pay_component_id;
        $this->amount = (string) $rate->amount;
        $this->effective_from = $this->toMonthInput($rate->effective_from?->toDateString());
        $this->effective_to = $this->toMonthInput($rate->effective_to?->toDateString());
        $this->status = $rate->status instanceof PayRateStatus
            ? $rate->status->value
            : (string) $rate->status;
        $this->remark = $rate->remark ?? '';
        $this->formError = null;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->formError = null;
    }

    public function save(PayRateService $rates): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;

        $rules = [
            'amount' => ['required', 'string'],
            'remark' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->editingId === null) {
            $rules['pay_component_id'] = ['required', 'integer'];
            $rules['effective_from'] = ['required', 'date_format:Y-m'];
        }

        $this->validate($rules);

        try {
            if ($this->editingId === null) {
                $rates->create([
                    'pay_component_id' => (int) $this->pay_component_id,
                    'amount' => $this->amount,
                    'effective_from' => $this->fromMonthInput($this->effective_from),
                    'effective_to' => null,
                    'status' => PayRateStatus::ACTIVE->value,
                    'remark' => $this->remark,
                    'company_id' => CompanyContext::id(),
                ]);
            } else {
                $rates->update(PayRate::query()->findOrFail($this->editingId), [
                    'amount' => $this->amount,
                    'remark' => $this->remark,
                ]);
            }
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeForm();
    }

    public function deactivate(int $id, PayRateService $rates): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;

        try {
            $rates->deactivate(PayRate::query()->findOrFail($id));
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function render(): View
    {
        $this->authorize('compensation.view');

        $query = PayRate::query()
            ->with('payComponent')
            ->orderByDesc('effective_from')
            ->orderByDesc('id');

        if ($this->filterStatus !== '') {
            $query->where('status', $this->filterStatus);
        }

        $attachable = [
            CalcMethod::FIXED->value,
            CalcMethod::PROPORTIONAL->value,
            CalcMethod::QUANTITY_RATE->value,
            CalcMethod::NIGHT_UNITS->value,
        ];

        $components = PayComponent::query()
            ->where('is_active', true)
            ->whereIn('method', $attachable)
            ->orderBy('display_order')
            ->orderBy('code')
            ->get();

        return view('payroll::livewire.pay-rates-index', [
            'rates' => $query->get(),
            'componentOptions' => $components
                ->map(fn (PayComponent $c) => [
                    'id' => (string) $c->id,
                    'label' => $c->code.' · '.$c->name,
                ])
                ->values()
                ->all(),
            'canManage' => auth()->user()?->can('compensation.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Pay rates',
            'moduleNav' => PayrollNav::items('pay-rates'),
        ]);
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

