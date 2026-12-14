<?php

namespace Modules\Leave\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Assignment;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Exceptions\InvalidLeaveRequest;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveApproverService;
use Modules\Leave\Services\LeaveBalanceService;
use Modules\Leave\Services\LeaveService;
use Modules\Leave\Support\LeaveNav;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Modules\Workflow\Enums\Decision;
use Modules\Workflow\Services\ApprovalService;

class LeaveRequests extends Component
{
    /** @var list<string> */
    public array $statuses = ['PENDING', 'APPROVED'];

    public bool $showForm = false;

    public ?int $editingRequestId = null;

    public string $employmentId = '';

    public string $leaveTypeId = '';

    public string $reason = '';

    public bool $preApproved = false;

    public string $sectionName = '';

    public string $approvedByEmploymentId = '';

    public string $approvedByName = '';

    /** @var list<array{date: string, dayType: string, period: string, coveringEmploymentId: string}> */
    public array $dateRows = [];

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
        $this->showForm = true;
        $this->editingRequestId = null;
        $this->error = '';
        $this->notice = '';
        $this->preApproved = false;
        $this->employmentId = '';
        $this->leaveTypeId = $this->defaultLeaveTypeId();
        $this->reason = '';
        $this->sectionName = '';
        $this->approvedByEmploymentId = '';
        $this->approvedByName = '';
        $this->dateRows = [$this->emptyDateRow()];
        $this->resetValidation();
    }

    public function edit(int $requestId): void
    {
        $this->authorize('leave.request');
        $this->error = '';
        $this->notice = '';

        $request = LeaveRequest::query()->with(['approvalRequest', 'employment.person'])->findOrFail($requestId);
        if ($request->status !== LeaveStatus::PENDING) {
            $this->error = 'Only pending leave can be edited.';

            return;
        }

        $approval = $request->approvalRequest;
        if ($approval === null || (int) $approval->current_step !== 1) {
            $this->error = 'This leave can only be edited before HOD approval.';

            return;
        }

        $user = $this->user();
        $isRequester = (int) $request->requested_by === (int) $user->id;
        if (! $isRequester && ! $user->can('leave.manage')) {
            $this->error = 'You may not edit this leave request.';

            return;
        }

        $portion = $request->portion;
        $dayType = $portion === LeavePortion::FULL ? 'FULL' : 'HALF';
        $period = $portion === LeavePortion::FULL
            ? 'MORNING'
            : $portion->value;

        $this->editingRequestId = $request->id;
        $this->showForm = true;
        $this->preApproved = false;
        $this->employmentId = (string) $request->employment_id;
        $this->leaveTypeId = (string) $request->leave_type_id;
        $this->reason = (string) ($request->reason ?? '');
        $this->dateRows = [[
            'date' => $request->date->toDateString(),
            'dayType' => $dayType,
            'period' => $period,
            'coveringEmploymentId' => $request->covering_employment_id !== null
                ? (string) $request->covering_employment_id
                : '',
        ]];
        $this->refreshSectionContext();
        $this->resetValidation();
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingRequestId = null;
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

    public function updatedEmploymentId(): void
    {
        $this->refreshSectionContext();
    }

    public function addDateRow(): void
    {
        if ($this->editingRequestId !== null) {
            return;
        }

        $this->dateRows[] = $this->emptyDateRow();
    }

    public function removeDateRow(int $index): void
    {
        if ($this->editingRequestId !== null) {
            return;
        }

        if (count($this->dateRows) <= 1) {
            $this->dateRows = [$this->emptyDateRow()];

            return;
        }

        unset($this->dateRows[$index]);
        $this->dateRows = array_values($this->dateRows);
    }

    public function updatedDateRows(mixed $value, ?string $key): void
    {
        if (! is_string($key) || ! str_ends_with($key, '.dayType')) {
            return;
        }

        $index = (int) explode('.', $key)[0];
        if (($this->dateRows[$index]['dayType'] ?? '') === 'FULL') {
            $this->dateRows[$index]['period'] = 'MORNING';
        }
    }

    public function save(): void
    {
        $this->authorize('leave.request');

        $rules = [
            'employmentId' => 'required|integer|exists:employments,id',
            'leaveTypeId' => 'required|integer|exists:leave_types,id',
            'approvedByEmploymentId' => 'required|integer|exists:employments,id',
            'reason' => 'nullable|string|max:500',
            'dateRows' => 'required|array|min:1',
            'dateRows.*.date' => 'required|date',
            'dateRows.*.dayType' => ['required', 'string', Rule::in(['FULL', 'HALF'])],
            'dateRows.*.period' => ['required', 'string', Rule::in(['MORNING', 'EVENING'])],
            'dateRows.*.coveringEmploymentId' => 'nullable|integer|exists:employments,id',
        ];

        if ($this->editingRequestId === null) {
            $rules['preApproved'] = 'boolean';
            $rules['dateRows'] = 'required|array|min:1';
        } else {
            $rules['dateRows'] = 'required|array|size:1';
        }

        $this->validate($rules, [
            'approvedByEmploymentId.required' => 'No leave approver is configured for this employee or section.',
        ]);

        $type = LeaveType::query()->findOrFail((int) $this->leaveTypeId);
        $employment = Employment::query()->findOrFail((int) $this->employmentId);
        $dates = collect($this->dateRows)->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString());

        if ($dates->duplicates()->isNotEmpty()) {
            $this->addError('dateRows', 'Each leave date must be unique.');

            return;
        }

        foreach ($this->dateRows as $index => $row) {
            if (($row['dayType'] ?? '') === 'HALF' && ! $type->allows_half_day) {
                $this->addError("dateRows.{$index}.dayType", 'This leave type does not allow half days.');

                return;
            }
        }

        $optsBase = [
            'approved_by_employment_id' => (int) $this->approvedByEmploymentId,
        ];
        if (trim($this->reason) !== '') {
            $optsBase['reason'] = trim($this->reason);
        }

        try {
            if ($this->editingRequestId !== null) {
                $row = $this->dateRows[0];
                $portion = ($row['dayType'] ?? '') === 'HALF'
                    ? LeavePortion::from($row['period'])
                    : LeavePortion::FULL;
                $opts = $optsBase;
                if (($row['coveringEmploymentId'] ?? '') !== '') {
                    $opts['covering_employment_id'] = (int) $row['coveringEmploymentId'];
                } else {
                    $opts['covering_employment_id'] = null;
                }

                $leave = LeaveRequest::query()->findOrFail($this->editingRequestId);
                app(LeaveService::class)->updatePending(
                    $leave,
                    $employment,
                    (int) $this->leaveTypeId,
                    $row['date'],
                    $portion,
                    $this->user(),
                    $opts,
                );
            } else {
                if ($this->preApproved) {
                    $optsBase['pre_approved'] = true;
                }

                DB::transaction(function () use ($employment, $optsBase) {
                    $service = app(LeaveService::class);
                    foreach ($this->dateRows as $row) {
                        $portion = ($row['dayType'] ?? '') === 'HALF'
                            ? LeavePortion::from($row['period'])
                            : LeavePortion::FULL;

                        $opts = $optsBase;
                        if (($row['coveringEmploymentId'] ?? '') !== '') {
                            $opts['covering_employment_id'] = (int) $row['coveringEmploymentId'];
                        }

                        $service->request(
                            $employment,
                            (int) $this->leaveTypeId,
                            $row['date'],
                            $portion,
                            $this->user(),
                            $opts,
                        );
                    }
                });
            }

            $this->showForm = false;
            $this->editingRequestId = null;
            $this->error = '';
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

    public function approveHod(int $requestId): void
    {
        $this->approveLeaveStep($requestId, 1);
    }

    public function approveHr(int $requestId): void
    {
        $this->approveLeaveStep($requestId, 2);
    }

    public function approveAllHod(): void
    {
        $this->approveAllForStep(1);
    }

    public function approveAllHr(): void
    {
        $this->approveAllForStep(2);
    }

    public function render(): View
    {
        $this->authorize('leave.view');
        $query = LeaveRequest::query()
            ->with([
                'employment.person',
                'leaveType',
                'coveringEmployment.person',
                'approvedByEmployment.person',
                'approvalRequest.actions',
            ])
            ->orderByDesc('date')
            ->orderByDesc('id');

        if ($this->statuses !== []) {
            $query->whereIn('status', $this->statuses);
        } else {
            $query->whereRaw('1 = 0');
        }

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

        $this->reconcileAttendedLeave($query);
        $requests = $query->get();
        $approvals = app(ApprovalService::class);
        $user = auth()->user();
        $approvalRows = [];
        $hodEligible = 0;
        $hrEligible = 0;
        foreach ($requests as $request) {
            $summary = $this->approvalSummary($request, $approvals, $user);
            $approvalRows[$request->id] = $summary;
            if ($summary['canApproveHod']) {
                $hodEligible++;
            }
            if ($summary['canApproveHr']) {
                $hrEligible++;
            }
        }

        return view('leave::livewire.leave-requests', [
            'requests' => $requests,
            'approvalRows' => $approvalRows,
            'employeeOptions' => $employeeOptions,
            'coveringOptions' => $coveringOptions,
            'sectionOptions' => $this->sectionFilterOptions(),
            'types' => LeaveType::query()->where('is_active', true)->orderBy('code')->get(),
            'balances' => $this->balances(),
            'allowsHalfDay' => (bool) ($selectedType?->allows_half_day ?? false),
            'canRequest' => auth()->user()?->can('leave.request') ?? false,
            'canApproveAny' => auth()->user()?->can('approval.act') ?? false,
            'hodEligibleCount' => $hodEligible,
            'hrEligibleCount' => $hrEligible,
            'isEditing' => $this->editingRequestId !== null,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Leave',
            'title' => 'Leave requests',
            'moduleNav' => LeaveNav::items('leave-requests'),
        ]);
    }

    private function approveLeaveStep(int $requestId, int $expectedStep): void
    {
        $this->error = '';
        $this->notice = '';

        try {
            $leaveRequest = LeaveRequest::query()->with('approvalRequest')->findOrFail($requestId);
            $approval = $leaveRequest->approvalRequest;
            if ($approval === null) {
                throw new InvalidLeaveRequest('This leave request has no approval flow.');
            }
            if ((int) $approval->current_step !== $expectedStep) {
                throw new InvalidLeaveRequest(
                    $expectedStep === 1
                        ? 'This leave is not waiting for HOD approval.'
                        : 'This leave is not waiting for HR approval.'
                );
            }

            app(ApprovalService::class)->approve($approval, $this->user());
        } catch (DomainException|AuthorizationException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function approveAllForStep(int $step): void
    {
        $this->authorize('approval.act');
        $this->error = '';
        $approvals = app(ApprovalService::class);
        $user = $this->user();
        $approved = 0;
        $skipped = 0;

        $query = $this->filteredLeaveQuery()->with('approvalRequest');
        foreach ($query->get() as $leave) {
            $summary = $this->approvalSummary($leave, $approvals, $user);
            $eligible = $step === 1 ? $summary['canApproveHod'] : $summary['canApproveHr'];
            if (! $eligible || $leave->approvalRequest === null) {
                continue;
            }

            try {
                $approvals->approve($leave->approvalRequest, $user);
                $approved++;
            } catch (DomainException) {
                $skipped++;
            }
        }

        $label = $step === 1 ? 'HOD' : 'HR';
        $this->notice = "Approved {$approved} waiting {$label}, skipped {$skipped}.";
    }

    private function filteredLeaveQuery()
    {
        $query = LeaveRequest::query()->orderByDesc('date')->orderByDesc('id');

        if ($this->statuses !== []) {
            $query->whereIn('status', $this->statuses);
        } else {
            $query->whereRaw('1 = 0');
        }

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
            if (! in_array($leave->status, [LeaveStatus::PENDING, LeaveStatus::APPROVED], true)) {
                continue;
            }

            $key = $leave->employment_id.'|'.$leave->date->toDateString();
            if (isset($voided[$key])) {
                continue;
            }
            $voided[$key] = true;
            $leaveService->voidIfAttended((int) $leave->employment_id, $leave->date->toDateString());
        }
    }

    /**
     * @return array{
     *     hodLabel: string,
     *     hrLabel: string,
     *     canApproveHod: bool,
     *     canApproveHr: bool,
     *     canEdit: bool,
     *     canCancel: bool
     * }
     */
    private function approvalSummary(LeaveRequest $request, ApprovalService $approvals, ?User $user): array
    {
        if ($request->status === LeaveStatus::APPROVED && $request->approval_request_id === null) {
            return [
                'hodLabel' => 'Pre-approved',
                'hrLabel' => 'Pre-approved',
                'canApproveHod' => false,
                'canApproveHr' => false,
                'canEdit' => false,
                'canCancel' => $user !== null && $user->can('leave.manage'),
            ];
        }

        $approval = $request->approvalRequest;
        if ($approval === null) {
            return [
                'hodLabel' => '—',
                'hrLabel' => '—',
                'canApproveHod' => false,
                'canApproveHr' => false,
                'canEdit' => false,
                'canCancel' => false,
            ];
        }

        $actions = $approval->actions ?? collect();
        $hodAction = $actions->first(fn ($action) => (int) $action->step === 1 && $action->decision === Decision::APPROVED);
        $hrAction = $actions->first(fn ($action) => (int) $action->step === 2 && $action->decision === Decision::APPROVED);
        $hodRejected = $actions->contains(fn ($action) => (int) $action->step === 1 && $action->decision === Decision::REJECTED);
        $hrRejected = $actions->contains(fn ($action) => (int) $action->step === 2 && $action->decision === Decision::REJECTED);

        $hodLabel = match (true) {
            $hodRejected => 'Rejected',
            $hodAction !== null && $hodAction->user_id === null => 'Skipped',
            $hodAction !== null => 'Approved',
            in_array($request->status, [LeaveStatus::CANCELLED, LeaveStatus::REJECTED], true) => '—',
            default => 'Pending',
        };

        $hrLabel = match (true) {
            $hrRejected => 'Rejected',
            $hrAction !== null => 'Approved',
            $hodRejected || $request->status === LeaveStatus::CANCELLED => '—',
            default => 'Pending',
        };

        $canAct = $user !== null && $approvals->canAct($approval, $user);
        $waitingHod = $request->status === LeaveStatus::PENDING && (int) $approval->current_step === 1;
        $canEdit = $user !== null
            && $waitingHod
            && ($user->can('leave.request') || $user->can('leave.manage'))
            && ((int) $request->requested_by === (int) $user->id || $user->can('leave.manage'));

        $canCancel = false;
        if ($user !== null) {
            if ($request->status === LeaveStatus::PENDING) {
                $canCancel = (int) $request->requested_by === (int) $user->id || $user->can('leave.manage');
            } elseif ($request->status === LeaveStatus::APPROVED) {
                $canCancel = $user->can('leave.manage');
            }
        }

        return [
            'hodLabel' => $hodLabel,
            'hrLabel' => $hrLabel,
            'canApproveHod' => $canAct && $waitingHod,
            'canApproveHr' => $canAct && (int) $approval->current_step === 2 && $request->status === LeaveStatus::PENDING,
            'canEdit' => $canEdit,
            'canCancel' => $canCancel,
        ];
    }

    /** @return list<array{label: string, available: string}> */
    private function balances(): array
    {
        if ($this->employmentId === '' || $this->leaveTypeId === '' || $this->dateRows === []) {
            return [];
        }

        $employment = Employment::query()->find((int) $this->employmentId);
        if ($employment === null) {
            return [];
        }

        $balances = app(LeaveBalanceService::class);
        $periods = app(PayPeriodService::class);
        $seen = [];
        $rows = [];

        foreach ($this->dateRows as $row) {
            if (($row['date'] ?? '') === '') {
                continue;
            }

            try {
                $day = Carbon::parse($row['date']);
            } catch (\Throwable) {
                continue;
            }

            $key = $day->format('Y-m');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $period = $periods->ensure($employment->company, (int) $day->year, (int) $day->month);
            $available = $balances->available($employment, (int) $this->leaveTypeId, $period);
            $rows[] = [
                'label' => $day->format('F Y'),
                'available' => $this->days($available),
            ];
        }

        return $rows;
    }

    private function refreshSectionContext(): void
    {
        $this->sectionName = '';
        $this->approvedByEmploymentId = '';
        $this->approvedByName = '';

        if ($this->employmentId === '') {
            return;
        }

        $employment = Employment::query()->find((int) $this->employmentId);
        if ($employment === null) {
            return;
        }

        $assignment = $employment->currentAssignment();
        if ($assignment !== null) {
            $unit = OrgUnit::query()->find($assignment->org_unit_id);
            $section = $this->resolveSectionUnit($unit);
            $this->sectionName = $section?->name ?? ($unit?->name ?? '');
        }

        $approver = app(LeaveApproverService::class)->resolve(
            $employment,
            now(config('app.timezone'))->toDateString(),
        );

        if ($approver === null) {
            return;
        }

        $this->approvedByEmploymentId = (string) $approver->id;
        $personName = (string) (Employment::withoutGlobalScopes()
            ->with('person')
            ->find($approver->id)
            ?->person
            ?->name_with_initials ?? '');
        $this->approvedByName = trim($approver->employee_no.' · '.$personName);
    }

    private function resolveSectionUnit(?OrgUnit $unit): ?OrgUnit
    {
        $current = $unit;
        while ($current !== null) {
            if ($current->type === OrgUnitType::SECTION) {
                return $current;
            }
            if ($current->type === OrgUnitType::DEPARTMENT) {
                return $current;
            }
            $current = $current->parent_id ? OrgUnit::withoutGlobalScopes()->find($current->parent_id) : null;
        }

        return $unit;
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
    private function sectionFilterOptions(): array
    {
        CompanyContext::ensureSoleSelected();
        $companyId = CompanyContext::id();
        $companyIds = $companyId !== null
            ? [$companyId]
            : CompanyContext::permittedIds();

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

    /** @return array{date: string, dayType: string, period: string, coveringEmploymentId: string} */
    private function emptyDateRow(): array
    {
        return [
            'date' => '',
            'dayType' => 'FULL',
            'period' => 'MORNING',
            'coveringEmploymentId' => '',
        ];
    }

    private function defaultLeaveTypeId(): string
    {
        $id = LeaveType::query()->where('code', 'ML')->where('is_active', true)->value('id');

        return $id !== null ? (string) $id : '';
    }

    /** @return list<array{id: string, label: string}> */
    private function activeEmployeeOptions(): array
    {
        CompanyContext::ensureSoleSelected();
        $companyId = CompanyContext::id();
        $companyIds = $companyId !== null
            ? [$companyId]
            : CompanyContext::permittedIds();

        if ($companyIds === []) {
            return [];
        }

        return Employment::withoutGlobalScopes()
            ->with('person')
            ->whereIn('company_id', $companyIds)
            ->where('status', EmploymentStatus::ACTIVE)
            ->where('hrmis_active', true)
            ->orderBy('employee_no')
            ->get()
            ->map(fn (Employment $employment) => [
                'id' => (string) $employment->id,
                'label' => trim($employment->employee_no.' · '.($employment->person?->name_with_initials ?? '')),
            ])
            ->values()
            ->all();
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
