<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Services\EmploymentService;
use Modules\CoreHr\Support\EditChangePreview;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\AttendanceAllowanceTier;
use Modules\Payroll\Models\EmployeeCompensation;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationRequestService;
use Modules\Payroll\Services\CompensationService;
use Modules\Payroll\Services\PayRateService;
use Modules\Payroll\Services\PayRuleService;

class EmployeeCompensationPanel extends Component
{
    public Employment $employment;

    /** When true, render the Profile sheet salary layout used by the list edit modal. */
    public bool $profileSheet = false;

    public bool $showCompensationForm = false;

    public bool $showComponentForm = false;

    public bool $editingComponent = false;

    public ?int $editingComponentId = null;

    public string $from = '';

    public string $basic_salary = '';

    public string $ot_rate_mode = 'CALCULATED';

    public string $ot_rate = '';

    public string $super_ot_rate = '';

    public string $attendance_tier_code = '';

    public string $change_reason = '';

    public string $component_kind = 'EARNING';

    public string $component_code = '';

    public string $component_amount = '';

    public string $component_from = '';

    public string $component_to = '';

    public string $component_note = '';

    public string $end_on = '';

    public ?string $formError = null;

    public ?string $notice = null;

    /** @var list<array{code: string, name: string, kind: string, amount: string}> */
    public array $draftComponents = [];

    /** @var list<array{employee_component_id: int, code: string, name: string, amount: string}> */
    public array $draftComponentChanges = [];

    public ?int $editingOpenComponentId = null;

    public string $editingOpenComponentName = '';

    public bool $hostelAvailable = false;

    public bool $foodBreakfast = false;

    public bool $foodLunch = false;

    public bool $foodDinner = false;

    public string $hostelPaidAmount = '';

    public string $breakfastAmount = '';

    public string $lunchAmount = '';

    public string $dinnerAmount = '';

    /** Read-only total of ticked breakfast, lunch and dinner pay rates. */
    public string $mealsAmount = '';

    public string $performanceAmount = '';

    public string $travelAmount = '';

    public function mount(Employment $employment, bool $profileSheet = false): void
    {
        $this->authorize('compensation.view');
        $this->employment = $employment;
        $this->profileSheet = $profileSheet;

        if ($this->profileSheet) {
            $this->fillProfileSheetFields(app(CompensationService::class));
        }
    }

    /** Prefill compensation fields for the profile sheet. */
    private function fillProfileSheetFields(CompensationService $compensation): void
    {
        $today = now(config('app.timezone'))->toDateString();
        $current = $compensation->on($this->employment, $today);
        $this->from = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $this->basic_salary = $current !== null ? (string) $current->basic_salary : '';
        $this->ot_rate_mode = $current?->ot_rate_mode instanceof OtRateMode
            ? $current->ot_rate_mode->value
            : OtRateMode::CALCULATED->value;
        $this->ot_rate = $current?->ot_rate !== null ? (string) $current->ot_rate : '';
        $this->super_ot_rate = $current?->super_ot_rate !== null ? (string) $current->super_ot_rate : '';
        $this->attendance_tier_code = $current?->attendance_tier_code ?? '';
        $this->change_reason = '';
        $this->component_kind = ComponentKind::EARNING->value;
        $this->component_code = '';
        $this->component_amount = '';
        $this->draftComponents = [];
        $this->draftComponentChanges = [];
        $this->editingOpenComponentId = null;
        $this->editingOpenComponentName = '';
        $this->hostelAvailable = (bool) $this->employment->hostel_available;
        $this->foodBreakfast = (bool) $this->employment->food_breakfast;
        $this->foodLunch = (bool) $this->employment->food_lunch;
        $this->foodDinner = (bool) $this->employment->food_dinner;
        $this->refreshFacilityPayRateAmounts();
        $this->fillMainComponentAmounts($compensation, $today);
    }

    private function fillMainComponentAmounts(CompensationService $compensation, string $today): void
    {
        $open = $compensation->componentsOn($this->employment, $today);
        $this->performanceAmount = $this->openComponentAmount($open, 'PERF');
        $this->travelAmount = $this->openComponentAmount($open, 'TRAVEL');
    }

    /** @param  Collection<int, EmployeeComponent>  $open */
    private function openComponentAmount($open, string $code): string
    {
        $row = $open->first(fn (EmployeeComponent $component) => $component->payComponent?->code === $code);

        return $row !== null ? (string) $row->amount : '';
    }

    public function updatedPerformanceAmount(): void
    {
        $this->syncMainComponentDraft('PERF', 'Performance allowance', $this->performanceAmount);
    }

    public function updatedTravelAmount(): void
    {
        $this->syncMainComponentDraft('TRAVEL', 'Travel allowance', $this->travelAmount);
    }

    private function syncMainComponentDraft(string $code, string $name, string $amount): void
    {
        if (! $this->profileSheet) {
            return;
        }

        $this->authorize('compensation.manage');
        $amount = trim($amount);

        $this->draftComponents = array_values(array_filter(
            $this->draftComponents,
            fn (array $draft) => $draft['code'] !== $code,
        ));
        $this->draftComponentChanges = array_values(array_filter(
            $this->draftComponentChanges,
            fn (array $change) => ($change['code'] ?? '') !== $code,
        ));

        if ($amount === '') {
            return;
        }

        $today = now(config('app.timezone'))->toDateString();
        $open = app(CompensationService::class)->componentsOn($this->employment, $today);
        $row = $open->first(fn (EmployeeComponent $component) => $component->payComponent?->code === $code);

        if ($row !== null) {
            if ((string) $row->amount === $amount) {
                return;
            }

            $this->draftComponentChanges[] = [
                'employee_component_id' => $row->id,
                'code' => $code,
                'name' => $name,
                'amount' => $amount,
            ];

            return;
        }

        $this->draftComponents[] = [
            'code' => $code,
            'name' => $name,
            'kind' => ComponentKind::EARNING->value,
            'amount' => $amount,
        ];
    }

    public function updatedHostelAvailable(): void
    {
        $this->hostelPaidAmount = $this->hostelAvailable
            ? $this->payRateDisplayAmount('HOSTEL')
            : '';
    }

    public function updatedFoodBreakfast(): void
    {
        $this->breakfastAmount = $this->foodBreakfast
            ? $this->payRateDisplayAmount('BREAKFAST')
            : '';
        $this->refreshMealsAmount();
    }

    public function updatedFoodLunch(): void
    {
        $this->lunchAmount = $this->foodLunch
            ? $this->payRateDisplayAmount('LUNCH')
            : '';
        $this->refreshMealsAmount();
    }

    public function updatedFoodDinner(): void
    {
        $this->dinnerAmount = $this->foodDinner
            ? $this->payRateDisplayAmount('DINNER')
            : '';
        $this->refreshMealsAmount();
    }

    /** Load an open component into Amount so it can be changed, then click +. */
    public function startEditOpenComponent(int $componentId): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;

        $row = EmployeeComponent::query()
            ->with('payComponent')
            ->where('employment_id', $this->employment->id)
            ->whereKey($componentId)
            ->firstOrFail();

        if ($row->effective_to !== null) {
            $this->formError = 'Only an open component can be changed.';

            return;
        }

        $this->editingOpenComponentId = $row->id;
        $this->editingOpenComponentName = (string) ($row->payComponent?->name ?? 'Component');
        $this->component_code = (string) ($row->payComponent?->code ?? '');
        $this->component_kind = $row->payComponent?->kind instanceof ComponentKind
            ? $row->payComponent->kind->value
            : (string) ($row->payComponent?->kind ?? ComponentKind::EARNING->value);
        $pending = collect($this->draftComponentChanges)
            ->firstWhere('employee_component_id', $row->id);
        $this->component_amount = $pending['amount'] ?? ($this->moneyText($row->amount) ?? '');
    }

    /** Queue an allowance/deduction line (or an edit of an open one) into the salary footer. */
    public function addDraftComponent(): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;

        if ($this->editingOpenComponentId !== null) {
            $this->validate([
                'component_amount' => ['required', 'string'],
            ]);

            $row = EmployeeComponent::query()
                ->with('payComponent')
                ->where('employment_id', $this->employment->id)
                ->whereKey($this->editingOpenComponentId)
                ->firstOrFail();

            $amount = $this->normalizedAmount($this->component_amount);
            if ($amount === null) {
                $this->formError = 'Enter an amount of zero or more.';

                return;
            }

            if ($this->moneyText($row->amount) === $amount) {
                $this->editingOpenComponentId = null;
                $this->editingOpenComponentName = '';
                $this->component_code = '';
                $this->component_amount = '';
                $this->component_kind = ComponentKind::EARNING->value;

                return;
            }

            $change = [
                'employee_component_id' => $row->id,
                'code' => (string) ($row->payComponent?->code ?? ''),
                'name' => (string) ($row->payComponent?->name ?? 'Component'),
                'amount' => $amount,
            ];

            $replaced = false;
            foreach ($this->draftComponentChanges as $i => $existing) {
                if ((int) $existing['employee_component_id'] === $row->id) {
                    $this->draftComponentChanges[$i] = $change;
                    $replaced = true;
                    break;
                }
            }
            if (! $replaced) {
                $this->draftComponentChanges[] = $change;
            }

            $this->editingOpenComponentId = null;
            $this->editingOpenComponentName = '';
            $this->component_code = '';
            $this->component_amount = '';
            $this->component_kind = ComponentKind::EARNING->value;

            return;
        }

        $this->validate([
            'component_code' => ['required', 'string'],
            'component_amount' => ['required', 'string'],
        ]);

        $component = PayComponent::query()
            ->where('code', $this->component_code)
            ->where('is_active', true)
            ->first();

        if ($component === null) {
            $this->formError = 'Select a valid allowance or deduction.';

            return;
        }

        foreach ($this->draftComponents as $draft) {
            if ($draft['code'] === $component->code) {
                $this->formError = $component->name.' is already in the list.';

                return;
            }
        }

        $amount = $this->normalizedAmount($this->component_amount);
        if ($amount === null) {
            $this->formError = 'Enter an amount of zero or more.';

            return;
        }

        $this->draftComponents[] = [
            'code' => $component->code,
            'name' => $component->name,
            'kind' => $component->kind instanceof ComponentKind
                ? $component->kind->value
                : (string) $component->kind,
            'amount' => $amount,
        ];

        $this->component_code = '';
        $this->component_amount = '';
        $this->component_kind = ComponentKind::EARNING->value;
    }

    public function removeDraftComponent(int $index): void
    {
        $this->authorize('compensation.manage');
        unset($this->draftComponents[$index]);
        $this->draftComponents = array_values($this->draftComponents);
    }

    public function cancelEditOpenComponent(): void
    {
        $this->editingOpenComponentId = null;
        $this->editingOpenComponentName = '';
        $this->component_code = '';
        $this->component_amount = '';
        $this->component_kind = ComponentKind::EARNING->value;
        $this->formError = null;
    }

    #[On('collect-edit-preview')]
    public function collectEditPreview(): array
    {
        $this->skipRender();

        if (! $this->profileSheet || ! auth()->user()?->can('compensation.manage')) {
            $this->dispatch('edit-preview-chunk', changes: []);

            return [];
        }

        $rows = $this->buildEditPreviewRows();
        $this->dispatch('edit-preview-chunk', changes: $rows);

        return $rows;
    }

    /** @return list<array{field: string, label: string, old: string, new: string}> */
    public function previewEditChanges(): array
    {
        $this->skipRender();

        if (! $this->profileSheet || ! auth()->user()?->can('compensation.manage')) {
            return [];
        }

        return $this->buildEditPreviewRows();
    }

    /** @return list<array{field: string, label: string, old: string, new: string}> */
    private function buildEditPreviewRows(): array
    {
        $today = now(config('app.timezone'))->toDateString();
        $current = app(CompensationService::class)->on($this->employment, $today);
        $rows = [];

        $add = function (string $field, mixed $old, mixed $new) use (&$rows): void {
            $oldDisplay = EditChangePreview::display($old);
            $newDisplay = EditChangePreview::display($new);
            if ($oldDisplay === $newDisplay) {
                return;
            }
            $rows[] = EditChangePreview::row(
                $field,
                EditChangePreview::labelFor($field),
                $old,
                $new,
            );
        };

        $add('basic_salary', $this->moneyText($current?->basic_salary), $this->moneyText($this->basic_salary !== '' ? $this->basic_salary : null));
        $add(
            'ot_rate_mode',
            $current?->ot_rate_mode instanceof OtRateMode ? $current->ot_rate_mode->value : $current?->ot_rate_mode,
            $this->ot_rate_mode !== '' ? $this->ot_rate_mode : null,
        );
        $add('ot_rate', $this->moneyText($current?->ot_rate), $this->moneyText($this->ot_rate !== '' ? $this->ot_rate : null));
        $add('super_ot_rate', $this->moneyText($current?->super_ot_rate), $this->moneyText($this->super_ot_rate !== '' ? $this->super_ot_rate : null));
        $add(
            'attendance_tier_code',
            $current?->attendance_tier_code,
            $this->attendance_tier_code !== '' ? $this->attendance_tier_code : null,
        );

        $open = app(CompensationService::class)->componentsOn($this->employment, $today);
        $this->addComponentPreview($rows, $open, 'PERF', 'Performance allowance', $this->performanceAmount);
        $this->addComponentPreview($rows, $open, 'TRAVEL', 'Travel allowance', $this->travelAmount);

        foreach ($this->draftComponentChanges as $change) {
            $code = (string) ($change['code'] ?? '');
            if (in_array($code, ['PERF', 'TRAVEL'], true)) {
                continue;
            }
            $row = $open->first(fn (EmployeeComponent $component) => (int) $component->id === (int) ($change['employee_component_id'] ?? 0));
            $rows[] = EditChangePreview::row(
                'component_'.$code,
                (string) ($change['name'] ?? $code),
                $this->moneyText($row?->amount),
                $this->moneyText($change['amount'] ?? null),
            );
        }

        foreach ($this->draftComponents as $draft) {
            $code = (string) ($draft['code'] ?? '');
            if ($code === '' || in_array($code, ['PERF', 'TRAVEL'], true)) {
                continue;
            }
            $rows[] = EditChangePreview::row(
                'component_'.$code,
                (string) ($draft['name'] ?? $code),
                null,
                $this->moneyText($draft['amount'] ?? null),
            );
        }

        $this->addUnsavedComponentPreview($rows, $open);

        $add('hostel_available', (bool) $this->employment->hostel_available, $this->hostelAvailable);
        $add('food_breakfast', (bool) $this->employment->food_breakfast, $this->foodBreakfast);
        $add('food_lunch', (bool) $this->employment->food_lunch, $this->foodLunch);
        $add('food_dinner', (bool) $this->employment->food_dinner, $this->foodDinner);

        return $rows;
    }

    /**
     * @param  list<array{field: string, label: string, old: string, new: string}>  $rows
     * @param  Collection<int, EmployeeComponent>  $open
     */
    private function addUnsavedComponentPreview(array &$rows, Collection $open): void
    {
        $amount = trim($this->component_amount);
        if ($amount === '') {
            return;
        }

        if ($this->editingOpenComponentId !== null) {
            $alreadyQueued = collect($this->draftComponentChanges)
                ->contains(fn (array $change) => (int) ($change['employee_component_id'] ?? 0) === (int) $this->editingOpenComponentId);
            if ($alreadyQueued) {
                return;
            }

            $row = $open->first(fn (EmployeeComponent $component) => (int) $component->id === (int) $this->editingOpenComponentId);
            $code = (string) ($row?->payComponent?->code ?? $this->component_code);
            if ($code === '' || in_array($code, ['PERF', 'TRAVEL'], true)) {
                return;
            }

            $old = $this->moneyText($row?->amount);
            $new = $this->moneyText($amount);
            if ($old === $new) {
                return;
            }

            $rows[] = EditChangePreview::row(
                'component_'.$code,
                (string) ($row?->payComponent?->name ?? $this->editingOpenComponentName ?: $code),
                $old,
                $new,
            );

            return;
        }

        $code = trim($this->component_code);
        if ($code === '' || in_array($code, ['PERF', 'TRAVEL'], true)) {
            return;
        }

        $alreadyQueued = collect($this->draftComponents)->contains(fn (array $draft) => ($draft['code'] ?? '') === $code)
            || $open->contains(fn (EmployeeComponent $component) => $component->payComponent?->code === $code);
        if ($alreadyQueued) {
            return;
        }

        $name = PayComponent::query()->where('code', $code)->value('name') ?: $code;
        $rows[] = EditChangePreview::row(
            'component_'.$code,
            (string) $name,
            null,
            $this->moneyText($amount),
        );
    }

    private function addComponentPreview(array &$rows, Collection $open, string $code, string $label, string $amount): void
    {
        $row = $open->first(fn (EmployeeComponent $component) => $component->payComponent?->code === $code);
        $old = $this->moneyText($row?->amount);
        $new = $this->moneyText(trim($amount) !== '' ? $amount : null);
        if ($old === $new) {
            return;
        }

        $rows[] = EditChangePreview::row('component_'.$code, $label, $old, $new);
    }

    private function compensationFieldsChanged(): bool
    {
        $today = now(config('app.timezone'))->toDateString();
        $current = app(CompensationService::class)->on($this->employment, $today);

        $pairs = [
            [$this->moneyText($current?->basic_salary), $this->moneyText($this->basic_salary !== '' ? $this->basic_salary : null)],
            [
                $current?->ot_rate_mode instanceof OtRateMode ? $current->ot_rate_mode->value : $current?->ot_rate_mode,
                $this->ot_rate_mode !== '' ? $this->ot_rate_mode : null,
            ],
            [$this->moneyText($current?->ot_rate), $this->moneyText($this->ot_rate !== '' ? $this->ot_rate : null)],
            [$this->moneyText($current?->super_ot_rate), $this->moneyText($this->super_ot_rate !== '' ? $this->super_ot_rate : null)],
            [
                $current?->attendance_tier_code,
                $this->attendance_tier_code !== '' ? $this->attendance_tier_code : null,
            ],
        ];

        foreach ($pairs as [$old, $new]) {
            if (EditChangePreview::display($old) !== EditChangePreview::display($new)) {
                return true;
            }
        }

        return false;
    }

    private function normalizedAmount(string $value): ?string
    {
        $clean = str_replace([',', ' '], '', trim($value));
        if ($clean === '' || ! is_numeric($clean)) {
            return null;
        }

        $amount = number_format((float) $clean, 2, '.', '');
        if (bccomp($amount, '0.00', 2) < 0) {
            return null;
        }

        return $amount;
    }

    private function moneyText(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            $clean = str_replace([',', ' '], '', trim((string) $value));
            if ($clean !== '' && is_numeric($clean)) {
                return number_format((float) $clean, 2, '.', '');
            }

            return trim((string) $value);
        }

        return number_format((float) $value, 2, '.', '');
    }

    #[On('save-edit-form')]
    public function saveFromEditForm(CompensationRequestService $requests, string $reason = '', string $effectiveDate = ''): void
    {
        if (! $this->profileSheet || ! auth()->user()?->can('compensation.manage')) {
            return;
        }

        $this->formError = null;
        $this->notice = null;

        $this->from = trim($effectiveDate) !== ''
            ? trim($effectiveDate)
            : CarbonImmutable::now(config('app.timezone'))->toDateString();
        if (trim($reason) !== '') {
            $this->change_reason = trim($reason);
        }

        if (! $this->saveFacilityFlags()) {
            return;
        }

        if (trim($this->component_amount) !== '' && ($this->editingOpenComponentId !== null || trim($this->component_code) !== '')) {
            $this->addDraftComponent();
            if ($this->formError !== null && $this->formError !== '') {
                $this->dispatch('edit-form-error', message: $this->formError);

                return;
            }
        }

        $sent = false;

        if ($this->basic_salary !== '' && $this->compensationFieldsChanged()) {
            $this->validate([
                'from' => ['required', 'date'],
                'basic_salary' => ['required', 'string'],
                'ot_rate_mode' => ['required', 'string'],
                'ot_rate' => ['nullable', 'string'],
                'super_ot_rate' => ['nullable', 'string'],
                'attendance_tier_code' => ['nullable', 'string'],
                'change_reason' => ['nullable', 'string'],
            ]);

            try {
                $approval = $requests->request(
                    auth()->user(),
                    'SET_COMPENSATION',
                    $this->employment,
                    [
                        'from' => $this->from,
                        'basic_salary' => $this->basic_salary,
                        'ot_rate_mode' => $this->ot_rate_mode,
                        'ot_rate' => $this->ot_rate !== '' ? $this->ot_rate : null,
                        'super_ot_rate' => $this->super_ot_rate !== '' ? $this->super_ot_rate : null,
                        'attendance_tier_code' => $this->attendance_tier_code !== '' ? $this->attendance_tier_code : null,
                        'change_reason' => $this->change_reason !== '' ? $this->change_reason : 'Compensation update',
                        'approval_module' => 'hrm',
                    ],
                );
                $sent = true;
                if ($approval !== null) {
                    $this->dispatch('edit-form-saved', message: 'Sent for approval.');
                }
            } catch (DomainException|AuthorizationException $e) {
                $this->formError = $e->getMessage();
                $this->dispatch('edit-form-error', message: $e->getMessage());

                return;
            }
        }

        $from = $this->from !== '' ? $this->from : now(config('app.timezone'))->toDateString();

        foreach ($this->draftComponents as $draft) {
            try {
                $approval = $requests->request(
                    auth()->user(),
                    'ADD_COMPONENT',
                    $this->employment,
                    [
                        'component_code' => $draft['code'],
                        'amount' => $draft['amount'],
                        'from' => $from,
                        'to' => null,
                        'note' => null,
                        'change_reason' => $this->change_reason !== '' ? $this->change_reason : null,
                        'approval_module' => 'hrm',
                    ],
                );
                $sent = true;
                if ($approval !== null) {
                    $this->dispatch('edit-form-saved', message: 'Sent for approval.');
                }
            } catch (DomainException|AuthorizationException $e) {
                $this->formError = $e->getMessage();
                $this->dispatch('edit-form-error', message: $e->getMessage());

                return;
            }
        }

        foreach ($this->draftComponentChanges as $change) {
            try {
                $approval = $requests->request(
                    auth()->user(),
                    'CHANGE_COMPONENT',
                    $this->employment,
                    [
                        'employee_component_id' => $change['employee_component_id'],
                        'amount' => $change['amount'],
                        'from' => $from,
                        'note' => null,
                        'change_reason' => $this->change_reason !== '' ? $this->change_reason : null,
                        'approval_module' => 'hrm',
                    ],
                );
                $sent = true;
                if ($approval !== null) {
                    $this->dispatch('edit-form-saved', message: 'Sent for approval.');
                }
            } catch (DomainException|AuthorizationException $e) {
                $this->formError = $e->getMessage();
                $this->dispatch('edit-form-error', message: $e->getMessage());

                return;
            }
        }

        if ($sent) {
            $this->draftComponents = [];
            $this->draftComponentChanges = [];
            $this->notice = 'Sent for approval.';
        }
    }

    public function openCompensation(CompensationService $compensation): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;
        $this->resetCompensationFields();

        $today = now(config('app.timezone'))->toDateString();
        $current = $compensation->on($this->employment, $today);

        if ($current !== null) {
            $this->basic_salary = (string) $current->basic_salary;
            $this->ot_rate_mode = $current->ot_rate_mode instanceof OtRateMode
                ? $current->ot_rate_mode->value
                : (string) $current->ot_rate_mode;
            $this->ot_rate = $current->ot_rate !== null ? (string) $current->ot_rate : '';
            $this->super_ot_rate = $current->super_ot_rate !== null ? (string) $current->super_ot_rate : '';
            $this->attendance_tier_code = $current->attendance_tier_code ?? '';
            $this->from = CarbonImmutable::now(config('app.timezone'))->toDateString();
        } else {
            $this->from = $today;
        }

        $this->showCompensationForm = true;
        $this->showComponentForm = false;
        $this->editingComponent = false;
        $this->editingComponentId = null;
    }

    public function openComponent(): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;
        $this->editingComponent = false;
        $this->editingComponentId = null;
        $this->component_kind = ComponentKind::EARNING->value;
        $this->component_code = '';
        $this->component_amount = '';
        $this->component_from = '';
        $this->component_to = '';
        $this->component_note = '';
        $this->showComponentForm = true;
        $this->showCompensationForm = false;
    }

    public function openEditComponent(int $componentId): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;

        $row = EmployeeComponent::query()
            ->with('payComponent')
            ->where('employment_id', $this->employment->id)
            ->whereKey($componentId)
            ->firstOrFail();

        if ($row->effective_to !== null) {
            $this->formError = 'Only an open component can be changed.';

            return;
        }

        $this->editingComponent = true;
        $this->editingComponentId = $row->id;
        $this->component_kind = $row->payComponent?->kind instanceof ComponentKind
            ? $row->payComponent->kind->value
            : (string) ($row->payComponent?->kind ?? ComponentKind::EARNING->value);
        $this->component_code = (string) ($row->payComponent?->code ?? '');
        $this->component_amount = (string) $row->amount;
        $this->component_from = now(config('app.timezone'))->toDateString();
        $this->component_to = '';
        $this->component_note = (string) ($row->note ?? '');
        $this->showComponentForm = true;
        $this->showCompensationForm = false;
    }

    public function updatedComponentKind(): void
    {
        if (! $this->editingComponent) {
            $this->component_code = '';
        }
    }

    public function closeForm(): void
    {
        $this->showCompensationForm = false;
        $this->showComponentForm = false;
        $this->editingComponent = false;
        $this->editingComponentId = null;
        $this->formError = null;
    }

    public function saveCompensation(CompensationRequestService $requests): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;
        $this->notice = null;

        $this->validate([
            'from' => ['required', 'date'],
            'basic_salary' => ['required', 'string'],
            'ot_rate_mode' => ['required', 'string'],
            'ot_rate' => ['nullable', 'string'],
            'super_ot_rate' => ['nullable', 'string'],
            'attendance_tier_code' => ['nullable', 'string'],
            'change_reason' => ['nullable', 'string'],
        ]);

        $this->submit($requests, 'SET_COMPENSATION', [
            'from' => $this->from,
            'basic_salary' => $this->basic_salary,
            'ot_rate_mode' => $this->ot_rate_mode,
            'ot_rate' => $this->ot_rate !== '' ? $this->ot_rate : null,
            'super_ot_rate' => $this->super_ot_rate !== '' ? $this->super_ot_rate : null,
            'attendance_tier_code' => $this->attendance_tier_code !== '' ? $this->attendance_tier_code : null,
            'change_reason' => $this->change_reason !== '' ? $this->change_reason : null,
        ]);
    }

    public function saveComponent(CompensationRequestService $requests): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;
        $this->notice = null;

        if ($this->editingComponent) {
            $this->validate([
                'editingComponentId' => ['required', 'integer'],
                'component_amount' => ['required', 'string'],
                'component_from' => ['required', 'date'],
                'component_note' => ['nullable', 'string'],
            ]);

            $this->submit($requests, 'CHANGE_COMPONENT', [
                'employee_component_id' => $this->editingComponentId,
                'amount' => $this->component_amount,
                'from' => $this->component_from,
                'note' => $this->component_note !== '' ? $this->component_note : null,
            ]);

            return;
        }

        $this->validate([
            'component_kind' => ['required', 'string', 'in:EARNING,DEDUCTION'],
            'component_code' => ['required', 'string'],
            'component_amount' => ['required', 'string'],
            'component_from' => ['required', 'date'],
            'component_to' => ['nullable', 'date'],
            'component_note' => ['nullable', 'string'],
        ]);

        $this->submit($requests, 'ADD_COMPONENT', [
            'component_code' => $this->component_code,
            'amount' => $this->component_amount,
            'from' => $this->component_from,
            'to' => $this->component_to !== '' ? $this->component_to : null,
            'note' => $this->component_note !== '' ? $this->component_note : null,
        ]);
    }

    public function endComponent(int $componentId, CompensationRequestService $requests): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;
        $this->notice = null;

        $this->validate([
            'end_on' => ['required', 'date'],
        ]);

        $this->submit($requests, 'END_COMPONENT', [
            'employee_component_id' => $componentId,
            'on' => $this->end_on,
        ]);
    }

    public function placeholder(array $params = []): string
    {
        return <<<'HTML'
        <section class="profile-section" data-edit-panel-loading>
            <h3 class="profile-section-title">Salary details</h3>
            <p class="bg-white px-3 py-4 text-sm text-slate-500">Loading salary details…</p>
        </section>
        HTML;
    }

    public function render(CompensationService $compensation): View
    {
        $this->authorize('compensation.view');

        $today = now(config('app.timezone'))->toDateString();
        $openComponents = $compensation->componentsOn($this->employment, $today);
        $openCodes = $openComponents
            ->map(fn (EmployeeComponent $row) => $row->payComponent?->code)
            ->filter()
            ->values()
            ->all();

        $excludeCodes = $openCodes;
        if ($this->profileSheet) {
            $excludeCodes = array_values(array_unique(array_merge($excludeCodes, ['PERF', 'TRAVEL'])));
        }
        $attachable = $this->attachablePayComponents($excludeCodes);
        $toOptions = fn ($rows) => $rows
            ->map(fn (PayComponent $component) => [
                'id' => $component->code,
                'label' => $component->name,
            ])
            ->values()
            ->all();

        $ofKind = fn (ComponentKind $kind) => $openComponents
            ->filter(fn (EmployeeComponent $row) => $row->payComponent?->kind === $kind)
            ->values();

        $rules = app(PayRuleService::class);
        $tiers = $this->attendanceTierOptions($today);
        $canManage = auth()->user()?->can('compensation.manage') ?? false;

        if ($this->profileSheet) {
            return view('payroll::livewire.employee-compensation-profile-sheet', [
                'earningComponents' => $ofKind(ComponentKind::EARNING),
                'deductionComponents' => $ofKind(ComponentKind::DEDUCTION),
                'attachableAll' => $toOptions($attachable),
                'tiers' => $tiers,
                'modes' => OtRateMode::cases(),
                'canManage' => $canManage,
                'footerAttendanceLabel' => $this->attendanceTierLabelFromOptions(
                    $this->attendance_tier_code !== '' ? $this->attendance_tier_code : null,
                    $tiers,
                ),
                'footerOtRate' => $this->footerOtRateAmount($compensation, $rules, $today),
            ]);
        }

        $current = $compensation->on($this->employment, $today);
        $history = EmployeeCompensation::query()
            ->where('employment_id', $this->employment->id)
            ->orderByDesc('effective_from')
            ->get();

        return view('payroll::livewire.employee-compensation-panel', [
            'current' => $current,
            'currentAttendanceLabel' => $this->attendanceTierDisplay(
                $current?->attendance_tier_code,
                $today,
                $rules,
            ),
            'history' => $history,
            'historyAttendanceLabels' => $history->mapWithKeys(
                fn (EmployeeCompensation $row) => [
                    $row->id => $this->attendanceTierDisplay(
                        $row->attendance_tier_code,
                        $row->effective_from->toDateString(),
                        $rules,
                    ),
                ],
            )->all(),
            'earningComponents' => $ofKind(ComponentKind::EARNING),
            'deductionComponents' => $ofKind(ComponentKind::DEDUCTION),
            'attachableEarnings' => $toOptions($attachable->filter(fn (PayComponent $c) => $c->kind === ComponentKind::EARNING)),
            'attachableDeductions' => $toOptions($attachable->filter(fn (PayComponent $c) => $c->kind === ComponentKind::DEDUCTION)),
            'attachableAll' => $toOptions($attachable),
            'tiers' => $tiers,
            'modes' => OtRateMode::cases(),
            'canManage' => $canManage,
            'footerAttendanceLabel' => $this->attendanceTierDisplay(
                $this->attendance_tier_code !== '' ? $this->attendance_tier_code : null,
                $today,
                $rules,
            ),
            'footerOtRate' => $this->footerOtRateAmount($compensation, $rules, $today),
        ]);
    }

    /** @param  list<string>  $excludeCodes */
    private function attachablePayComponents(array $excludeCodes)
    {
        return PayComponent::query()
            ->where('is_active', true)
            ->whereIn('method', [
                CalcMethod::FIXED->value,
                CalcMethod::PROPORTIONAL->value,
                CalcMethod::QUANTITY_RATE->value,
                CalcMethod::NIGHT_UNITS->value,
            ])
            ->when($excludeCodes !== [], fn ($q) => $q->whereNotIn('code', $excludeCodes))
            ->orderBy('display_order')
            ->orderBy('code')
            ->get(['code', 'name', 'kind']);
    }

    /** @return list<array{code: string, label: string, base_amount?: string}> */
    private function attendanceTierOptions(?string $on = null): array
    {
        $on ??= now(config('app.timezone'))->toDateString();

        return once(function () use ($on) {
            return AttendanceAllowanceTier::query()
                ->whereDate('effective_from', '<=', $on)
                ->where(function ($q) use ($on) {
                    $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on);
                })
                ->orderBy('code')
                ->orderByDesc('effective_from')
                ->get(['code', 'base_amount', 'effective_from'])
                ->unique('code')
                ->values()
                ->map(fn (AttendanceAllowanceTier $tier) => [
                    'code' => $tier->code,
                    'label' => $tier->code.' — '.number_format((float) $tier->base_amount, 0, '.', ','),
                    'base_amount' => (string) $tier->base_amount,
                ])
                ->all();
        });
    }

    /** @param  list<array{code: string, label: string, base_amount?: string}>  $tiers */
    private function attendanceTierLabelFromOptions(?string $code, array $tiers): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        foreach ($tiers as $tier) {
            if ($tier['code'] !== $code) {
                continue;
            }

            $amount = $tier['base_amount'] ?? null;
            if ($amount === null || $amount === '') {
                return $code;
            }

            return $code.' ('.number_format((float) $amount, 2, '.', ',').')';
        }

        return $code;
    }

    private function attendanceTierDisplay(?string $code, string $on, PayRuleService $rules): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        $tier = $rules->tier($code, $on);
        if ($tier === null) {
            return $code;
        }

        return $code.' ('.number_format((float) $tier->base_amount, 2, '.', ',').')';
    }

    private function resetCompensationFields(): void
    {
        $this->from = '';
        $this->basic_salary = '';
        $this->ot_rate_mode = OtRateMode::CALCULATED->value;
        $this->ot_rate = '';
        $this->super_ot_rate = '';
        $this->attendance_tier_code = '';
        $this->change_reason = '';
    }

    private function saveFacilityFlags(): bool
    {
        foreach ([
            'HOSTEL' => [$this->hostelAvailable, 'hostelPaidAmount', 'No hostel pay rate is set for this company.'],
            'BREAKFAST' => [$this->foodBreakfast, 'breakfastAmount', 'No breakfast pay rate is set for this company.'],
            'LUNCH' => [$this->foodLunch, 'lunchAmount', 'No lunch pay rate is set for this company.'],
            'DINNER' => [$this->foodDinner, 'dinnerAmount', 'No dinner pay rate is set for this company.'],
        ] as $code => [$enabled, $amountProp, $message]) {
            if ($enabled && trim($this->{$amountProp}) === '') {
                $this->{$amountProp} = $this->payRateDisplayAmount($code);
            }
            if ($enabled && trim($this->{$amountProp}) === '') {
                $this->formError = $message;
                $this->dispatch('edit-form-error', message: $message);

                return false;
            }
        }

        $employment = $this->employment;
        $changed = (bool) $employment->hostel_available !== $this->hostelAvailable
            || (bool) $employment->food_breakfast !== $this->foodBreakfast
            || (bool) $employment->food_lunch !== $this->foodLunch
            || (bool) $employment->food_dinner !== $this->foodDinner;

        if (! $changed) {
            return true;
        }

        try {
            $this->employment = app(EmploymentService::class)->updateEmploymentDetails($employment, [
                'hostel_available' => $this->hostelAvailable,
                'food_breakfast' => $this->foodBreakfast,
                'food_lunch' => $this->foodLunch,
                'food_dinner' => $this->foodDinner,
            ]);
            $this->dispatch('facility-flags-updated', [
                'hostel_available' => $this->hostelAvailable,
                'food_breakfast' => $this->foodBreakfast,
                'food_lunch' => $this->foodLunch,
                'food_dinner' => $this->foodDinner,
            ]);
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
            $this->dispatch('edit-form-error', message: $e->getMessage());

            return false;
        }

        return true;
    }

    private function refreshFacilityPayRateAmounts(): void
    {
        $amounts = $this->facilityPayRateAmounts(array_keys(PayRateService::FLAG_CODES));

        $this->hostelPaidAmount = $this->hostelAvailable ? ($amounts['HOSTEL'] ?? '') : '';
        $this->breakfastAmount = $this->foodBreakfast ? ($amounts['BREAKFAST'] ?? '') : '';
        $this->lunchAmount = $this->foodLunch ? ($amounts['LUNCH'] ?? '') : '';
        $this->dinnerAmount = $this->foodDinner ? ($amounts['DINNER'] ?? '') : '';
        $this->refreshMealsAmount();
    }

    private function refreshMealsAmount(): void
    {
        if (! $this->foodBreakfast && ! $this->foodLunch && ! $this->foodDinner) {
            $this->mealsAmount = '';

            return;
        }

        $on = $this->from !== ''
            ? $this->from
            : now(config('app.timezone'))->toDateString();
        $total = app(PayRateService::class)->mealsTotalForFlags(
            (int) $this->employment->company_id,
            $this->foodBreakfast,
            $this->foodLunch,
            $this->foodDinner,
            $on,
        );
        $this->mealsAmount = number_format((float) str_replace(',', '', $total), 2, '.', ',');
    }

    private function payRateDisplayAmount(string $componentCode): string
    {
        return $this->facilityPayRateAmounts([$componentCode])[$componentCode] ?? '';
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    private function facilityPayRateAmounts(array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        $on = $this->from !== ''
            ? $this->from
            : now(config('app.timezone'))->toDateString();

        $raw = app(PayRateService::class)->currentAmountsFor(
            (int) $this->employment->company_id,
            $codes,
            $on,
        );

        $display = [];
        foreach ($raw as $code => $amount) {
            $display[$code] = number_format((float) $amount, 2, '.', ',');
        }

        return $display;
    }

    /** OT amount shown in the salary footer (FIXED = entered rate; CALCULATED = from basic). */
    private function footerOtRateAmount(CompensationService $compensation, PayRuleService $rules, string $on): ?string
    {
        if ($this->ot_rate_mode === OtRateMode::FIXED->value) {
            return $this->ot_rate !== '' ? $this->ot_rate : null;
        }

        if ($this->ot_rate_mode !== OtRateMode::CALCULATED->value || trim($this->basic_salary) === '') {
            return null;
        }

        try {
            $payRules = $rules->rulesFor($this->employment->company, $on);
        } catch (\Throwable) {
            return null;
        }

        $row = new EmployeeCompensation([
            'basic_salary' => $this->basic_salary,
            'ot_rate_mode' => OtRateMode::CALCULATED->value,
        ]);

        return $compensation->otRate($row, $payRules);
    }

    /** @param  array<string, mixed>  $data */
    private function submit(CompensationRequestService $requests, string $operation, array $data): void
    {
        try {
            $approval = $requests->request(
                auth()->user(),
                $operation,
                $this->employment,
                array_merge($data, ['approval_module' => 'hrm']),
            );
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        } catch (AuthorizationException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->notice = $approval === null ? 'Saved.' : 'Sent for approval.';
        $this->closeForm();
    }
}
