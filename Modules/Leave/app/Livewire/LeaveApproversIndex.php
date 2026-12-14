<?php

namespace Modules\Leave\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeaveApproverStatus;
use Modules\Leave\Models\LeaveApprover;
use Modules\Leave\Services\LeaveApproverService;
use Modules\Leave\Support\LeaveNav;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;

class LeaveApproversIndex extends Component
{
    public bool $showForm = false;

    public string $scopeType = 'SECTION';

    public string $employmentId = '';

    public string $orgUnitId = '';

    public string $approverEmploymentId = '';

    public string $effectiveFrom = '';

    public string $error = '';

    public function mount(): void
    {
        $this->authorize('leave.view');
        CompanyContext::ensureSoleSelected();
        $this->effectiveFrom = now(config('app.timezone'))->toDateString();
    }

    public function openCreate(): void
    {
        $this->authorize('leave.manage');
        CompanyContext::ensureSoleSelected();
        $this->resetForm();
        $this->showForm = true;

        if ($this->resolvedCompanyId() === null) {
            $this->error = 'Select a company first.';
            $this->showForm = false;
        }
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(): void
    {
        $this->authorize('leave.manage');
        CompanyContext::ensureSoleSelected();

        $companyId = $this->resolvedCompanyId();
        if ($companyId === null) {
            $this->error = 'Select a company first.';

            return;
        }

        $rules = [
            'scopeType' => ['required', 'string', Rule::in(['EMPLOYEE', 'SECTION'])],
            'approverEmploymentId' => 'required|integer|exists:employments,id',
            'effectiveFrom' => 'required|date',
        ];

        if ($this->scopeType === 'EMPLOYEE') {
            $rules['employmentId'] = 'required|integer|exists:employments,id';
        } else {
            $rules['orgUnitId'] = 'required|integer|exists:org_units,id';
        }

        $this->validate($rules);

        try {
            app(LeaveApproverService::class)->create([
                'company_id' => $companyId,
                'employment_id' => $this->scopeType === 'EMPLOYEE' ? (int) $this->employmentId : null,
                'org_unit_id' => $this->scopeType === 'SECTION' ? (int) $this->orgUnitId : null,
                'approver_employment_id' => (int) $this->approverEmploymentId,
                'location_id' => null,
                'status' => LeaveApproverStatus::ACTIVE,
                'effective_from' => $this->effectiveFrom,
            ], $this->user());

            $this->showForm = false;
            $this->error = '';
            $this->resetForm();
        } catch (DomainException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function end(int $id): void
    {
        $this->authorize('leave.manage');

        try {
            $row = LeaveApprover::query()->findOrFail($id);
            app(LeaveApproverService::class)->end($row, now(config('app.timezone'))->toDateString(), $this->user());
            $this->error = '';
        } catch (DomainException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function resetForm(): void
    {
        $this->scopeType = 'SECTION';
        $this->employmentId = '';
        $this->orgUnitId = '';
        $this->approverEmploymentId = '';
        $this->effectiveFrom = now(config('app.timezone'))->toDateString();
        $this->error = '';
        $this->resetValidation();
    }

    public function render(): View
    {
        $this->authorize('leave.view');
        CompanyContext::ensureSoleSelected();
        $companyId = $this->resolvedCompanyId();
        $employeeOptions = $this->activeEmployeeOptions($companyId);

        $sectionOptions = OrgUnit::withoutGlobalScopes()
            ->whereIn('type', [OrgUnitType::SECTION, OrgUnitType::DEPARTMENT])
            ->where('is_active', true)
            ->when(
                $companyId !== null,
                fn ($q) => $q->where('company_id', $companyId),
                fn ($q) => $q->whereIn('company_id', CompanyContext::permittedIds()),
            )
            ->orderBy('name')
            ->get()
            ->map(fn (OrgUnit $unit) => [
                'id' => (string) $unit->id,
                'label' => $unit->name.' ('.$unit->type->value.')',
            ])
            ->values()
            ->all();

        return view('leave::livewire.leave-approvers-index', [
            'rows' => LeaveApprover::query()
                ->with(['employment.person', 'orgUnit', 'approverEmployment.person', 'location', 'changedBy'])
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->get(),
            'employeeOptions' => $employeeOptions,
            'sectionOptions' => $sectionOptions,
            'approverOptions' => $employeeOptions,
            'canManage' => auth()->user()?->can('leave.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Leave',
            'title' => 'Leave approvers',
            'moduleNav' => LeaveNav::items('leave-approvers'),
        ]);
    }

    /** @return list<array{id: string, label: string}> */
    private function activeEmployeeOptions(?int $companyId): array
    {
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

    private function resolvedCompanyId(): ?int
    {
        return CompanyContext::id();
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
