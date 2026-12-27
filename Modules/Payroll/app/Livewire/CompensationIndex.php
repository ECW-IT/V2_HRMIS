<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Component;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\AttendanceAllowanceTier;
use Modules\Payroll\Models\EmployeeCompensation;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationRequestService;
use Modules\Payroll\Services\CompensationService;
use Modules\Payroll\Services\PayRuleService;
use Modules\Payroll\Support\PayrollNav;
use Modules\Workflow\Enums\ApprovalStatus;

class CompensationIndex extends Component
{
    public string $employmentId = '';

    /** @var list<string> */
    public array $selectedEmploymentIds = [];

    public string $amountMode = 'same';

    /** @var array<string, string> */
    public array $perEmployeeAmounts = [];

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

    public string $component_code = '';

    public string $component_amount = '';

    public string $component_from = '';

    public string $component_to = '';

    public string $component_note = '';

    public string $end_on = '';

    public ?string $formError = null;

    public ?string $notice = null;

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function openCompensation(CompensationService $compensation): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;
        $this->resetCompensationFields();

        $employment = $this->selectedEmployment();
        if ($employment !== null) {
            $today = now(config('app.timezone'))->toDateString();
            $current = $compensation->on($employment, $today);

            if ($current !== null) {
                $this->basic_salary = (string) $current->basic_salary;
                $this->ot_rate_mode = $current->ot_rate_mode instanceof OtRateMode
                    ? $current->ot_rate_mode->value
                    : (string) $current->ot_rate_mode;
                $this->ot_rate = $current->ot_rate !== null ? (string) $current->ot_rate : '';
                $this->super_ot_rate = $current->super_ot_rate !== null ? (string) $current->super_ot_rate : '';
                $this->attendance_tier_code = $current->attendance_tier_code ?? '';
                $this->from = CarbonImmutable::now(config('app.timezone'))->startOfMonth()->addMonth()->toDateString();
            }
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
        $this->component_code = '';
        $this->component_amount = '';
        $this->component_from = '';
        $this->component_to = '';
        $this->component_note = '';
        $this->amountMode = 'same';
        $this->perEmployeeAmounts = [];
        $this->selectedEmploymentIds = $this->employmentId !== '' ? [$this->employmentId] : [];
        $this->showComponentForm = true;
        $this->showCompensationForm = false;
    }

    public function updatedSelectedEmploymentIds(): void
    {
        $this->syncPerEmployeeAmounts();
    }

    public function updatedAmountMode(): void
    {
        $this->syncPerEmployeeAmounts();
    }

    public function openEditComponent(int $componentId): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;

        $employment = $this->selectedEmployment();
        if ($employment === null) {
            $this->formError = 'Choose an employee.';

            return;
        }

        $row = EmployeeComponent::query()
            ->with('payComponent')
            ->where('employment_id', $employment->id)
            ->whereKey($componentId)
            ->firstOrFail();

        if ($row->effective_to !== null) {
            $this->formError = 'Only an open component can be changed.';

            return;
        }

        $this->editingComponent = true;
        $this->editingComponentId = $row->id;
        $this->component_code = (string) ($row->payComponent?->code ?? '');
        $this->component_amount = (string) $row->amount;
        $this->component_from = now(config('app.timezone'))->toDateString();
        $this->component_to = '';
        $this->component_note = (string) ($row->note ?? '');
        $this->selectedEmploymentIds = [];
        $this->perEmployeeAmounts = [];
        $this->showComponentForm = true;
        $this->showCompensationForm = false;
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
            'employmentId' => ['required', 'integer'],
            'from' => ['required', 'date'],
            'basic_salary' => ['required', 'string'],
            'ot_rate_mode' => ['required', 'string'],
            'ot_rate' => ['nullable', 'string'],
            'super_ot_rate' => ['nullable', 'string'],
            'attendance_tier_code' => ['nullable', 'string'],
            'change_reason' => ['nullable', 'string'],
        ]);

        $this->submit($requests, 'SET_COMPENSATION', Employment::query()->findOrFail((int) $this->employmentId), [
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
                'employmentId' => ['required', 'integer'],
                'editingComponentId' => ['required', 'integer'],
                'component_amount' => ['required', 'string'],
                'component_from' => ['required', 'date'],
                'component_note' => ['nullable', 'string'],
            ]);

            $this->submit($requests, 'CHANGE_COMPONENT', Employment::query()->findOrFail((int) $this->employmentId), [
                'employee_component_id' => $this->editingComponentId,
                'amount' => $this->component_amount,
                'from' => $this->component_from,
                'note' => $this->component_note !== '' ? $this->component_note : null,
            ]);

            return;
        }

        $this->validate([
            'selectedEmploymentIds' => ['required', 'array', 'min:1'],
            'selectedEmploymentIds.*' => ['integer'],
            'amountMode' => ['required', 'in:same,different'],
            'component_code' => ['required', 'string'],
            'component_from' => ['required', 'date'],
            'component_to' => ['nullable', 'date'],
            'component_note' => ['nullable', 'string'],
            'component_amount' => [$this->amountMode === 'same' ? 'required' : 'nullable', 'string'],
        ]);

        if ($this->amountMode === 'different') {
            foreach ($this->selectedEmploymentIds as $id) {
                $amount = trim((string) ($this->perEmployeeAmounts[(string) $id] ?? ''));
                if ($amount === '') {
                    $this->formError = 'Enter an amount for each selected employee.';

                    return;
                }
            }
        }

        $user = auth()->user();
        $saved = 0;
        $pending = 0;

        foreach ($this->selectedEmploymentIds as $id) {
            $employment = Employment::query()->findOrFail((int) $id);

            if ($user?->person_id !== null && (int) $user->person_id === (int) $employment->person_id) {
                $this->formError = 'You cannot change your own compensation. Remove yourself from the selection.';

                return;
            }

            $amount = $this->amountMode === 'same'
                ? $this->component_amount
                : (string) ($this->perEmployeeAmounts[(string) $id] ?? '');

            try {
                $approval = $requests->request(
                    $user,
                    'ADD_COMPONENT',
                    $employment,
                    [
                        'component_code' => $this->component_code,
                        'amount' => $amount,
                        'from' => $this->component_from,
                        'to' => $this->component_to !== '' ? $this->component_to : null,
                        'note' => $this->component_note !== '' ? $this->component_note : null,
                    ],
                );
            } catch (DomainException|AuthorizationException $e) {
                $this->formError = $e->getMessage();

                return;
            }

            $status = $approval->status instanceof ApprovalStatus
                ? $approval->status
                : ApprovalStatus::from((string) $approval->status);

            if ($status === ApprovalStatus::APPROVED) {
                $saved++;
            } else {
                $pending++;
            }
        }

        $count = $saved + $pending;
        if ($pending > 0 && $saved === 0) {
            $this->notice = 'Sent for approval for '.$count.' employees.';
        } elseif ($pending > 0) {
            $this->notice = 'Saved for '.$saved.' employees; sent for approval for '.$pending.'.';
        } else {
            $this->notice = 'Saved for '.$count.' employees.';
        }

        $this->closeForm();
    }

    public function endComponent(int $componentId, CompensationRequestService $requests): void
    {
        $this->authorize('compensation.manage');
        $this->formError = null;
        $this->notice = null;

        $this->validate([
            'employmentId' => ['required', 'integer'],
            'end_on' => ['required', 'date'],
        ]);

        $this->submit($requests, 'END_COMPONENT', Employment::query()->findOrFail((int) $this->employmentId), [
            'employee_component_id' => $componentId,
            'on' => $this->end_on,
        ]);
    }

    public function render(CompensationService $compensation): View
    {
        $this->authorize('compensation.view');

        $employment = $this->selectedEmployment();

        $today = now(config('app.timezone'))->toDateString();
        $employments = Employment::query()->with('person')->orderBy('employee_no')->get();
        $rules = app(PayRuleService::class);
        $current = $employment !== null ? $compensation->on($employment, $today) : null;
        $history = $employment !== null
            ? EmployeeCompensation::query()->where('employment_id', $employment->id)->orderByDesc('effective_from')->get()
            : collect();

        return view('payroll::livewire.compensation-index', [
            'employments' => $employments,
            'employment' => $employment,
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
            'components' => $employment !== null
                ? EmployeeComponent::query()->where('employment_id', $employment->id)->with('payComponent')->orderByDesc('effective_from')->get()
                : collect(),
            'payComponents' => PayComponent::query()->where('is_active', true)->orderBy('code')->get(),
            'tiers' => $this->attendanceTierOptions(),
            'modes' => OtRateMode::cases(),
            'canManage' => auth()->user()?->can('compensation.manage') ?? false,
            'selectedEmployments' => $employments->whereIn('id', array_map('intval', $this->selectedEmploymentIds))->values(),
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Compensation',
            'moduleNav' => PayrollNav::items('compensation'),
        ]);
    }

    /** @return list<array{code: string, label: string}> */
    private function attendanceTierOptions(): array
    {
        return AttendanceAllowanceTier::query()
            ->orderBy('code')
            ->get(['code', 'base_amount'])
            ->unique('code')
            ->values()
            ->map(fn (AttendanceAllowanceTier $tier) => [
                'code' => $tier->code,
                'label' => $tier->code.' — '.number_format((float) $tier->base_amount, 0, '.', ','),
            ])
            ->all();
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

    private function selectedEmployment(): ?Employment
    {
        if ($this->employmentId === '') {
            return null;
        }

        return Employment::query()->with('person')->find((int) $this->employmentId);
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

    private function syncPerEmployeeAmounts(): void
    {
        if ($this->amountMode !== 'different') {
            return;
        }

        $next = [];
        foreach ($this->selectedEmploymentIds as $id) {
            $key = (string) $id;
            $next[$key] = (string) ($this->perEmployeeAmounts[$key] ?? '');
        }
        $this->perEmployeeAmounts = $next;
    }

    /** @param  array<string, mixed>  $data */
    private function submit(CompensationRequestService $requests, string $operation, Employment $employment, array $data): void
    {
        try {
            $approval = $requests->request(
                auth()->user(),
                $operation,
                $employment,
                $data,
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
