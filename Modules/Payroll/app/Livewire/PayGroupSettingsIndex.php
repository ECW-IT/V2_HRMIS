<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use App\Support\UniqueCode;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Models\PayGroupSetting;
use Modules\Payroll\Services\PayGroupService;
use Modules\Payroll\Services\PayRuleService;
use Modules\Payroll\Support\PayrollNav;

class PayGroupSettingsIndex extends Component
{
    public bool $showForm = false;

    public bool $showGroupForm = false;

    public bool $showEndForm = false;

    public ?int $editingGroupId = null;

    public ?int $editingSettingId = null;

    public ?int $endingSettingId = null;

    public string $group_code = '';

    public string $group_name = '';

    public string $end_on = '';

    public string $pay_group_id = '';

    public string $min_full_days = '25.00';

    public string $absence_divisor = '30';

    public string $extra_day_divisor = '30';

    public string $extra_day_multiplier = '1.50';

    public bool $extra_day_epf_liable = false;

    public string $bonus_package_limit = '';

    public string $late_day_divisor = '';

    public string $late_hours_per_day = '';

    public string $late_hours_per_month = '240';

    public string $late_cap_minutes = '120';

    public string $late_grace_minutes = '0';

    public string $holiday_work_divisor = '30';

    public string $ot_hours_divisor = '240';

    public string $ot_multiplier = '1.50';

    public string $ot_grace_minutes = '30';

    public string $half_day_late_minutes = '120';

    public string $effective_from = '';

    public ?string $formError = null;

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function openCreateGroup(): void
    {
        $this->authorize('payroll.config');
        $this->closeForm();
        $this->closeEndForm();
        $this->editingGroupId = null;
        $this->group_code = '';
        $this->group_name = '';
        $this->formError = null;
        $this->showGroupForm = true;
    }

    public function openEditGroup(int $id): void
    {
        $this->authorize('payroll.config');
        $group = PayGroup::query()->findOrFail($id);
        $this->closeForm();
        $this->closeEndForm();
        $this->editingGroupId = $group->id;
        $this->group_code = $group->code;
        $this->group_name = $group->name;
        $this->formError = null;
        $this->showGroupForm = true;
    }

    public function closeGroupForm(): void
    {
        $this->showGroupForm = false;
        $this->editingGroupId = null;
        $this->formError = null;
    }

    public function saveGroup(PayGroupService $groups): void
    {
        $this->authorize('payroll.config');
        $this->formError = null;

        if ($this->editingGroupId === null && trim($this->group_code) === '') {
            $this->group_code = UniqueCode::fromName(
                $this->group_name,
                fn (string $code): bool => PayGroup::query()->where('code', $code)->exists(),
                20,
                'PAYGRP',
            );
        }

        $this->validate([
            'group_code' => ['required', 'string', 'max:20'],
            'group_name' => ['required', 'string', 'max:80'],
        ]);

        try {
            if ($this->editingGroupId === null) {
                $groups->create($this->group_code, $this->group_name);
            } else {
                $groups->update(PayGroup::query()->findOrFail($this->editingGroupId), $this->group_name);
            }
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeGroupForm();
    }

    public function deactivateGroup(int $id, PayGroupService $groups): void
    {
        $this->authorize('payroll.config');

        try {
            $groups->deactivate(PayGroup::query()->findOrFail($id));
        } catch (DomainException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function openCreate(): void
    {
        $this->authorize('payroll.config');
        $this->closeGroupForm();
        $this->closeEndForm();
        $this->formError = null;
        $this->editingSettingId = null;
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEditSetting(int $id): void
    {
        $this->authorize('payroll.config');
        $setting = PayGroupSetting::query()->findOrFail($id);
        if ($setting->effective_to !== null) {
            session()->flash('error', 'A closed pay group setting cannot be edited.');

            return;
        }

        $this->closeGroupForm();
        $this->closeEndForm();
        $this->editingSettingId = $setting->id;
        $this->fillFromSetting($setting);
        $this->formError = null;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingSettingId = null;
        $this->formError = null;
    }

    public function openEndSetting(int $id): void
    {
        $this->authorize('payroll.config');
        $setting = PayGroupSetting::query()->findOrFail($id);
        if ($setting->effective_to !== null) {
            session()->flash('error', 'This pay group setting is already closed.');

            return;
        }

        $this->closeGroupForm();
        $this->closeForm();
        $this->endingSettingId = $setting->id;
        $this->end_on = '';
        $this->formError = null;
        $this->showEndForm = true;
    }

    public function closeEndForm(): void
    {
        $this->showEndForm = false;
        $this->endingSettingId = null;
        $this->end_on = '';
        $this->formError = null;
    }

    public function endSetting(PayRuleService $rules): void
    {
        $this->authorize('payroll.config');
        $this->formError = null;

        $this->validate([
            'end_on' => ['required', 'date'],
        ]);

        try {
            $rules->closePayGroupSettings(
                PayGroupSetting::query()->findOrFail($this->endingSettingId),
                $this->end_on,
            );
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeEndForm();
    }

    public function updatedPayGroupId(string $value): void
    {
        if ($this->editingSettingId !== null || $value === '') {
            return;
        }

        $current = PayGroupSetting::query()
            ->where('pay_group_id', (int) $value)
            ->whereNull('effective_to')
            ->orderByDesc('effective_from')
            ->first();

        if ($current === null) {
            return;
        }

        $this->fillFromSetting($current);
    }

    public function save(PayRuleService $rules): void
    {
        $this->authorize('payroll.config');
        $this->formError = null;

        $ruleset = [
            'min_full_days' => ['required', 'string'],
            'absence_divisor' => ['required', 'integer', 'min:1'],
            'extra_day_divisor' => ['required', 'integer', 'min:1'],
            'extra_day_multiplier' => ['required', 'string'],
            'extra_day_epf_liable' => ['boolean'],
            'bonus_package_limit' => ['nullable', 'string'],
            'late_day_divisor' => ['nullable', 'string'],
            'late_hours_per_day' => ['nullable', 'string'],
            'late_hours_per_month' => ['nullable', 'string'],
            'late_cap_minutes' => ['required', 'integer', 'min:0'],
            'late_grace_minutes' => ['required', 'integer', 'min:0'],
            'holiday_work_divisor' => ['required', 'integer', 'min:1'],
            'ot_hours_divisor' => ['required', 'integer', 'min:1'],
            'ot_multiplier' => ['required', 'string'],
            'ot_grace_minutes' => ['required', 'integer', 'min:0'],
            'half_day_late_minutes' => ['required', 'integer', 'min:0'],
        ];

        if ($this->editingSettingId === null) {
            $ruleset['pay_group_id'] = ['required', 'integer', 'exists:pay_groups,id'];
            $ruleset['effective_from'] = ['required', 'date'];
        }

        $this->validate($ruleset);

        try {
            if ($this->editingSettingId === null) {
                $rules->setPayGroupSettings(
                    PayGroup::query()->findOrFail((int) $this->pay_group_id),
                    $this->settingsPayload(),
                    $this->effective_from,
                );
            } else {
                $rules->updateOpenPayGroupSettings(
                    PayGroupSetting::query()->findOrFail($this->editingSettingId),
                    $this->settingsPayload(),
                );
            }
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeForm();
    }

    public function render(): View
    {
        $this->authorize('payroll.view');

        return view('payroll::livewire.pay-group-settings-index', [
            'groups' => PayGroup::query()->orderBy('name')->get(),
            'activeGroups' => PayGroup::query()->where('is_active', true)->orderBy('name')->get(),
            'rows' => PayGroupSetting::query()->with('payGroup')->orderBy('pay_group_id')->orderByDesc('effective_from')->get(),
            'canConfigure' => auth()->user()?->can('payroll.config') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Pay group settings',
            'moduleNav' => PayrollNav::items('pay-group-settings'),
        ]);
    }

    /** @return array<string, mixed> */
    private function settingsPayload(): array
    {
        return [
            'min_full_days' => $this->min_full_days,
            'absence_divisor' => (int) $this->absence_divisor,
            'extra_day_divisor' => (int) $this->extra_day_divisor,
            'extra_day_multiplier' => $this->extra_day_multiplier,
            'extra_day_epf_liable' => $this->extra_day_epf_liable,
            'bonus_package_limit' => $this->bonus_package_limit !== '' ? $this->bonus_package_limit : null,
            'late_day_divisor' => $this->late_day_divisor !== '' ? $this->late_day_divisor : null,
            'late_hours_per_day' => $this->late_hours_per_day !== '' ? $this->late_hours_per_day : null,
            'late_hours_per_month' => $this->late_hours_per_month !== '' ? $this->late_hours_per_month : null,
            'late_cap_minutes' => (int) $this->late_cap_minutes,
            'late_grace_minutes' => (int) $this->late_grace_minutes,
            'holiday_work_divisor' => (int) $this->holiday_work_divisor,
            'ot_hours_divisor' => (int) $this->ot_hours_divisor,
            'ot_multiplier' => $this->ot_multiplier,
            'ot_grace_minutes' => (int) $this->ot_grace_minutes,
            'half_day_late_minutes' => (int) $this->half_day_late_minutes,
        ];
    }

    private function fillFromSetting(PayGroupSetting $current): void
    {
        $this->pay_group_id = (string) $current->pay_group_id;
        $this->min_full_days = (string) $current->min_full_days;
        $this->absence_divisor = (string) $current->absence_divisor;
        $this->extra_day_divisor = (string) $current->extra_day_divisor;
        $this->extra_day_multiplier = (string) $current->extra_day_multiplier;
        $this->extra_day_epf_liable = (bool) $current->extra_day_epf_liable;
        $this->bonus_package_limit = $current->bonus_package_limit !== null ? (string) $current->bonus_package_limit : '';
        $this->late_day_divisor = $current->late_day_divisor !== null ? (string) $current->late_day_divisor : '';
        $this->late_hours_per_day = $current->late_hours_per_day !== null ? (string) $current->late_hours_per_day : '';
        $this->late_hours_per_month = $current->late_hours_per_month !== null ? (string) $current->late_hours_per_month : '';
        $this->late_cap_minutes = (string) $current->late_cap_minutes;
        $this->late_grace_minutes = (string) $current->late_grace_minutes;
        $this->holiday_work_divisor = (string) $current->holiday_work_divisor;
        $this->ot_hours_divisor = (string) $current->ot_hours_divisor;
        $this->ot_multiplier = (string) $current->ot_multiplier;
        $this->ot_grace_minutes = (string) $current->ot_grace_minutes;
        $this->half_day_late_minutes = (string) $current->half_day_late_minutes;
        $this->effective_from = $current->effective_from->toDateString();
    }

    private function resetForm(): void
    {
        $this->pay_group_id = '';
        $this->min_full_days = '25.00';
        $this->absence_divisor = '30';
        $this->extra_day_divisor = '30';
        $this->extra_day_multiplier = '1.50';
        $this->extra_day_epf_liable = false;
        $this->bonus_package_limit = '';
        $this->late_day_divisor = '';
        $this->late_hours_per_day = '';
        $this->late_hours_per_month = '240';
        $this->late_cap_minutes = '120';
        $this->late_grace_minutes = '0';
        $this->holiday_work_divisor = '30';
        $this->ot_hours_divisor = '240';
        $this->ot_multiplier = '1.50';
        $this->ot_grace_minutes = '30';
        $this->half_day_late_minutes = '120';
        $this->effective_from = '';
    }
}
