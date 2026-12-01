<?php

namespace Modules\Leave\Livewire;

use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Attendance\Support\AttendanceNav;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Models\LeavePolicy;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeavePolicyService;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\EmployeeCategory;

class LeavePoliciesIndex extends Component
{
    public ?int $filterTypeId = null;

    public ?int $editingId = null;

    public bool $showForm = false;

    public ?int $leaveTypeId = null;

    public ?int $companyId = null;

    public ?int $employeeCategoryId = null;

    public string $employmentType = '';

    public string $daysPerPeriod = '8.0';

    public string $effectiveFrom = '';

    public ?int $whoEmploymentId = null;

    public string $whoDate = '';

    public ?string $whoResult = null;

    public function mount(): void
    {
        $this->authorize('leave.view');
        $this->effectiveFrom = Carbon::now(config('app.timezone'))->toDateString();
        $this->whoDate = $this->effectiveFrom;
    }

    public function openCreate(): void
    {
        $this->authorize('leave.manage');
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorize('leave.manage');
        $policy = LeavePolicy::query()->findOrFail($id);
        $this->editingId = $policy->id;
        $this->leaveTypeId = (int) $policy->leave_type_id;
        $this->companyId = $policy->company_id !== null ? (int) $policy->company_id : null;
        $this->employeeCategoryId = $policy->employee_category_id !== null ? (int) $policy->employee_category_id : null;
        $this->employmentType = (string) ($policy->employment_type ?? '');
        $this->daysPerPeriod = (string) $policy->days_per_period;
        $this->effectiveFrom = $policy->effective_from?->toDateString() ?? $this->effectiveFrom;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('leave.manage');

        $data = $this->validate([
            'leaveTypeId' => 'required|integer|exists:leave_types,id',
            'companyId' => 'nullable|integer|exists:companies,id',
            'employeeCategoryId' => 'nullable|integer|exists:employee_categories,id',
            'employmentType' => 'nullable|string|max:12',
            'daysPerPeriod' => 'required|numeric|min:0',
            'effectiveFrom' => 'required|date',
        ]);

        $payload = [
            'leave_type_id' => $data['leaveTypeId'],
            'company_id' => $data['companyId'] ?: null,
            'employee_category_id' => $data['employeeCategoryId'] ?: null,
            'employment_type' => $data['employmentType'] !== '' ? $data['employmentType'] : null,
            'days_per_period' => $data['daysPerPeriod'],
            'effective_from' => $data['effectiveFrom'],
        ];

        if ($this->editingId) {
            LeavePolicy::query()->whereKey($this->editingId)->update($payload);
        } else {
            LeavePolicy::query()->create([
                ...$payload,
                'effective_to' => null,
            ]);
        }

        $this->resetForm();
        $this->showForm = false;
    }

    public function end(int $id): void
    {
        $this->authorize('leave.manage');
        $policy = LeavePolicy::query()->findOrFail($id);
        $today = Carbon::now(config('app.timezone'))->toDateString();
        $from = Carbon::parse($policy->effective_from)->toDateString();
        $policy->update([
            'effective_to' => $from >= $today ? $today : Carbon::parse($today)->subDay()->toDateString(),
        ]);
    }

    public function whoGetsWhat(LeavePolicyService $policies): void
    {
        $this->authorize('leave.view');
        $this->validate([
            'whoEmploymentId' => 'required|integer|exists:employments,id',
            'whoDate' => 'required|date',
            'filterTypeId' => 'nullable|integer|exists:leave_types,id',
        ]);

        $employment = Employment::query()->findOrFail($this->whoEmploymentId);
        $typeId = $this->filterTypeId ?? LeaveType::query()->where('code', 'ML')->value('id');
        $policy = $policies->resolve($employment, (int) $typeId, $this->whoDate);

        if ($policy === null) {
            $this->whoResult = 'No policy applies.';

            return;
        }

        $why = [];
        $why[] = $policy->company_id ? 'company' : 'any company';
        $why[] = $policy->employee_category_id ? 'category' : 'any category';
        $why[] = $policy->employment_type ? 'employment type '.$policy->employment_type : 'any employment type';
        $this->whoResult = "{$policy->days_per_period} days/period (matched: ".implode(', ', $why).')';
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->leaveTypeId = null;
        $this->companyId = null;
        $this->employeeCategoryId = null;
        $this->employmentType = '';
        $this->daysPerPeriod = '8.0';
        $this->effectiveFrom = Carbon::now(config('app.timezone'))->toDateString();
        $this->resetValidation();
    }

    public function render(): View
    {
        $query = LeavePolicy::query()->with(['leaveType', 'company', 'employeeCategory'])->orderByDesc('effective_from');
        if ($this->filterTypeId) {
            $query->where('leave_type_id', $this->filterTypeId);
        }

        return view('leave::livewire.leave-policies-index', [
            'policies' => $query->get(),
            'types' => LeaveType::query()->orderBy('code')->get(),
            'companies' => Company::query()->orderBy('name')->get(),
            'categories' => EmployeeCategory::query()->orderBy('level')->orderBy('name')->get(),
            'employmentTypes' => EmploymentType::cases(),
            'employments' => Employment::query()->with('person')->orderBy('employee_no')->limit(500)->get(),
            'canManage' => auth()->user()?->can('leave.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Time & Leave',
            'title' => 'Leave policies',
            'moduleNav' => AttendanceNav::items('leave-policies'),
        ]);
    }
}
