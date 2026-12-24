<?php

namespace Modules\Leave\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Assignment;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveBalanceService;
use Modules\Leave\Services\LeaveService;
use Modules\Leave\Support\LeaveNav;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;

class LeaveRequests extends Component
{
    public bool $showForm = false;

    public string $applyMode = 'employee';

    public string $employmentId = '';

    public string $departmentId = '';

    /** @var list<string> */
    public array $selectedEmploymentIds = [];

    public string $leaveTypeId = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $dayType = 'FULL';

    public string $period = 'MORNING';

    public string $coveringEmploymentId = '';

    public string $reason = '';

    public string $error = '';

    public string $notice = '';

    public string $filterDateFrom = '';

    public string $filterDateTo = '';

    public string $filterOrgUnitId = '';

    public string $filterEmploymentId = '';

    public function mount(): void
    {
        $this->authorize('leave.view');
        $today = now(config('app.timezone'))->toDateString();
        $this->filterDateFrom = $today;
        $this->filterDateTo = $today;
    }

    public function openForm(): void
    {
        $this->authorize('leave.request');
        $today = now(config('app.timezone'))->toDateString();
        $this->showForm = true;
        $this->error = '';
        $this->notice = '';
        $this->applyMode = 'employee';
        $this->employmentId = '';
        $this->departmentId = '';
        $this->selectedEmploymentIds = [];
        $this->leaveTypeId = $this->defaultLeaveTypeId();
        $this->dateFrom = $today;
        $this->dateTo = $today;
        $this->dayType = 'FULL';
        $this->period = 'MORNING';
        $this->coveringEmploymentId = '';
        $this->reason = '';
        $this->resetValidation();
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->error = '';
        $this->resetValidation();
    }

    public function clearFilters(): void
    {
        $today = now(config('app.timezone'))->toDateString();
        $this->filterDateFrom = $today;
        $this->filterDateTo = $today;
        $this->filterOrgUnitId = '';
        $this->filterEmploymentId = '';
    }

    public function updatedApplyMode(): void
    {
        $this->employmentId = '';
        $this->departmentId = '';
        $this->selectedEmploymentIds = [];
        $this->coveringEmploymentId = '';
        $this->resetValidation();
    }

    public function updatedDepartmentId(): void
    {
        $this->selectedEmploymentIds = [];
    }

    public function selectAllDepartmentEmployees(): void
    {
        $this->selectedEmploymentIds = array_column($this->departmentEmployeeOptions(), 'id');
    }

    public function clearDepartmentEmployees(): void
    {
        $this->selectedEmploymentIds = [];
    }

    public function updatedDayType(): void
    {
        if ($this->dayType === 'FULL') {
            $this->period = 'MORNING';
        }
    }

    public function save(): void
    {
        $this->authorize('leave.request');
        $this->error = '';
        $this->notice = '';

        $rules = [
            'applyMode' => ['required', Rule::in(['employee', 'department'])],
            'leaveTypeId' => 'required|integer|exists:leave_types,id',
            'dateFrom' => 'required|date',
            'dateTo' => 'required|date|after_or_equal:dateFrom',
            'dayType' => ['required', Rule::in(['FULL', 'HALF'])],
            'period' => ['required', Rule::in(['MORNING', 'EVENING'])],
            'reason' => 'nullable|string|max:500',
        ];

        if ($this->applyMode === 'employee') {
            $rules['employmentId'] = 'required|integer|exists:employments,id';
            $rules['coveringEmploymentId'] = 'nullable|integer|exists:employments,id';
        } else {
            $rules['departmentId'] = 'required|integer|exists:org_units,id';
            $rules['selectedEmploymentIds'] = 'required|array|min:1';
            $rules['selectedEmploymentIds.*'] = 'integer|exists:employments,id';
        }

        $this->validate($rules, [
            'dateTo.after_or_equal' => 'The date to must be on or after the date from.',
            'selectedEmploymentIds.required' => 'Choose at least one employee.',
            'selectedEmploymentIds.min' => 'Choose at least one employee.',
        ]);

        $type = LeaveType::query()->findOrFail((int) $this->leaveTypeId);
        if ($this->dayType === 'HALF' && ! $type->allows_half_day) {
            $this->addError('dayType', 'This leave type does not allow half days.');

            return;
        }

        $portion = $this->dayType === 'HALF' ? LeavePortion::from($this->period) : LeavePortion::FULL;
        $employmentIds = $this->applyMode === 'employee'
            ? [(int) $this->employmentId]
            : array_map('intval', $this->selectedEmploymentIds);

        $opts = [];
        if (trim($this->reason) !== '') {
            $opts['reason'] = trim($this->reason);
        }
        if ($this->applyMode === 'employee' && $this->coveringEmploymentId !== '') {
            $opts['covering_employment_id'] = (int) $this->coveringEmploymentId;
        }

        try {
            app(LeaveService::class)->applyRange(
                $employmentIds,
                (int) $this->leaveTypeId,
                $this->dateFrom,
                $this->dateTo,
                $portion,
                $this->user(),
                $opts,
            );

            $count = count(array_unique($employmentIds));
            $this->notice = "Leave applied for {$count} employee(s).";
            $this->showForm = false;
            $this->resetValidation();
        } catch (DomainException|AuthorizationException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function cancel(int $requestId): void
    {
        try {
            $request = LeaveRequest::query()->findOrFail($requestId);
            app(LeaveService::class)->cancel($request, $this->user());
            $this->error = '';
        } catch (DomainException|AuthorizationException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render(): View
    {
        $this->authorize('leave.view');
        $query = $this->filteredLeaveQuery()->with([
            'employment.person',
            'leaveType',
            'coveringEmployment.person',
        ]);

        $this->reconcileAttendedLeave($query);
        $requests = $query->get();

        $selectedType = $this->leaveTypeId !== ''
            ? LeaveType::query()->find((int) $this->leaveTypeId)
            : null;

        $employeeOptions = $this->activeEmployeeOptions();
        $coveringOptions = collect($employeeOptions)
            ->when(
                $this->employmentId !== '',
                fn ($rows) => $rows->reject(fn (array $row) => $row['id'] === (string) $this->employmentId),
            )
            ->values()
            ->all();

        $sectionOptions = $this->sectionFilterOptions();

        return view('leave::livewire.leave-requests', [
            'requests' => $requests,
            'employeeOptions' => $employeeOptions,
            'coveringOptions' => $coveringOptions,
            'sectionOptions' => $sectionOptions,
            'departmentEmployees' => $this->departmentEmployeeOptions(),
            'types' => LeaveType::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedType' => $selectedType,
            'selectedTypeRule' => $selectedType !== null ? self::typeRule($selectedType) : '',
            'balance' => $this->balance($selectedType),
            'allowsHalfDay' => (bool) ($selectedType?->allows_half_day ?? false) && $this->dateFrom !== '' && $this->dateFrom === $this->dateTo,
            'canRequest' => auth()->user()?->can('leave.request') ?? false,
            'canCancel' => auth()->user()?->can('leave.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Leave',
            'title' => 'Leave requests',
            'moduleNav' => LeaveNav::items('leave-requests'),
        ]);
    }

    public static function typeRule(LeaveType $type): string
    {
        return match (true) {
            $type->deducts_balance => 'Uses leave count',
            $type->counts_as_credited => 'Counts as present',
            default => 'Counts as absent',
        };
    }

    private function filteredLeaveQuery()
    {
        $query = LeaveRequest::query()
            ->where('status', LeaveStatus::APPROVED)
            ->orderByDesc('date')
            ->orderByDesc('id');

        if ($this->filterDateFrom !== '') {
            $query->whereDate('date', '>=', Carbon::parse($this->filterDateFrom)->toDateString());
        }
        if ($this->filterDateTo !== '') {
            $query->whereDate('date', '<=', Carbon::parse($this->filterDateTo)->toDateString());
        }
        if ($this->filterEmploymentId !== '') {
            $query->where('employment_id', (int) $this->filterEmploymentId);
        }
        if ($this->filterOrgUnitId !== '') {
            $employmentIds = $this->employmentIdsForOrgUnitFilter((int) $this->filterOrgUnitId);
            if ($employmentIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('employment_id', $employmentIds);
            }
        }

        return $query;
    }

    private function reconcileAttendedLeave($query): void
    {
        $leaveService = app(LeaveService::class);
        $voided = [];

        foreach ((clone $query)->get(['id', 'employment_id', 'date', 'status']) as $leave) {
            $key = $leave->employment_id.'|'.$leave->date->toDateString();
            if (isset($voided[$key])) {
                continue;
            }
            $voided[$key] = true;
            $leaveService->voidIfAttended((int) $leave->employment_id, $leave->date->toDateString());
        }
    }

    /** @return array{label: string, available: string}|null */
    private function balance(?LeaveType $type): ?array
    {
        if ($type === null || ! $type->deducts_balance || $this->applyMode !== 'employee'
            || $this->employmentId === '' || $this->dateFrom === '') {
            return null;
        }

        $employment = Employment::query()->find((int) $this->employmentId);
        if ($employment === null) {
            return null;
        }

        try {
            $day = Carbon::parse($this->dateFrom);
        } catch (\Throwable) {
            return null;
        }

        $period = app(PayPeriodService::class)->ensure($employment->company, (int) $day->year, (int) $day->month);
        $available = app(LeaveBalanceService::class)->available($employment, (int) $type->id, $period);

        return [
            'label' => $day->format('F Y'),
            'available' => $this->days($available),
        ];
    }

    /** @return list<int> */
    private function employmentIdsForOrgUnitFilter(int $orgUnitId): array
    {
        $unit = OrgUnit::withoutGlobalScopes()->find($orgUnitId);
        if ($unit === null) {
            return [];
        }

        $orgUnitIds = [$unit->id];
        if ($unit->type === OrgUnitType::DEPARTMENT) {
            $childIds = OrgUnit::withoutGlobalScopes()
                ->where('parent_id', $unit->id)
                ->where('type', OrgUnitType::SECTION)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $orgUnitIds = array_merge($orgUnitIds, $childIds);
        }

        $today = now(config('app.timezone'))->toDateString();

        return Assignment::query()
            ->whereIn('org_unit_id', $orgUnitIds)
            ->effectiveOn($today)
            ->pluck('employment_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<array{id: string, label: string}> */
    private function departmentEmployeeOptions(): array
    {
        if ($this->applyMode !== 'department' || $this->departmentId === '') {
            return [];
        }

        $ids = $this->employmentIdsForOrgUnitFilter((int) $this->departmentId);
        if ($ids === []) {
            return [];
        }

        return $this->employeeOptionsQuery()
            ->whereIn('id', $ids)
            ->get()
            ->map(fn (Employment $employment) => self::employeeOption($employment))
            ->values()
            ->all();
    }

    /** @return list<int> */
    private function companyIds(): array
    {
        CompanyContext::ensureSoleSelected();
        $companyId = CompanyContext::id();

        return $companyId !== null ? [$companyId] : CompanyContext::permittedIds();
    }

    /** Departments and sections, used by both the list filter and department-wise apply. @return list<array{id: string, label: string}> */
    private function sectionFilterOptions(): array
    {
        $companyIds = $this->companyIds();
        if ($companyIds === []) {
            return [];
        }

        return OrgUnit::withoutGlobalScopes()
            ->whereIn('company_id', $companyIds)
            ->whereIn('type', [OrgUnitType::SECTION, OrgUnitType::DEPARTMENT])
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (OrgUnit $unit) => [
                'id' => (string) $unit->id,
                'label' => $unit->name.' ('.$unit->type->value.')',
            ])
            ->values()
            ->all();
    }

    private function defaultLeaveTypeId(): string
    {
        $id = LeaveType::query()->where('is_active', true)->orderBy('name')->value('id');

        return $id !== null ? (string) $id : '';
    }

    private function employeeOptionsQuery()
    {
        return Employment::withoutGlobalScopes()
            ->with('person')
            ->whereIn('company_id', $this->companyIds())
            ->where('status', EmploymentStatus::ACTIVE)
            ->where('hrmis_active', true)
            ->orderBy('employee_no');
    }

    /** @return list<array{id: string, label: string}> */
    private function activeEmployeeOptions(): array
    {
        if ($this->companyIds() === []) {
            return [];
        }

        return $this->employeeOptionsQuery()
            ->get()
            ->map(fn (Employment $employment) => self::employeeOption($employment))
            ->values()
            ->all();
    }

    /** @return array{id: string, label: string} */
    private static function employeeOption(Employment $employment): array
    {
        return [
            'id' => (string) $employment->id,
            'label' => trim($employment->employee_no.' · '.($employment->person?->displayCallingName() ?? '')),
        ];
    }

    private function days(float $value): string
    {
        return fmod($value, 1.0) === 0.0 ? (string) (int) $value : number_format($value, 2);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
