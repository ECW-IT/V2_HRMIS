<?php

namespace Modules\Workflow\Livewire;

use App\Exceptions\Domain\DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Workflow\Models\ApprovalDefinition;
use Modules\Workflow\Models\ApprovalRequest;
use Modules\Workflow\Services\ApprovalService;
use Modules\Workflow\Support\ApprovalReviewPresenter;

class MyApprovals extends Component
{
    /** @var array<string, list<string>> */
    private const MODULE_CODES = [
        'attendance' => ['ATTENDANCE_ADJUSTMENT', 'LEAVE_REQUEST'],
        'hrm' => ['EMPLOYEE_CHANGE', 'EMPLOYEE_EXIT'],
        'payroll' => [
            'COMPENSATION_CHANGE',
            'SALARY_ADVANCE',
            'SALARY_ADVANCE_GROUP',
            'LOAN',
            'PAY_RUN_OVERRIDE',
        ],
    ];

    public string $tab = 'waiting';

    public string $moduleFilter = '';

    public string $typeFilter = '';

    public ?int $selectedId = null;

    public string $remarks = '';

    /** @var list<int|string> */
    public array $selectedIds = [];

    public string $notice = '';

    public bool $rejectOpen = false;

    /** @var list<int> */
    public array $rejectIds = [];

    public bool $rejectBulk = false;

    public function updatedTab(): void
    {
        $this->selectedIds = [];
        $this->notice = '';
        $this->closeReject();
    }

    public function updatedModuleFilter(): void
    {
        $this->typeFilter = '';
        $this->selectedIds = [];
        $this->notice = '';
        $this->closeReject();
    }

    public function updatedTypeFilter(): void
    {
        $this->selectedIds = [];
        $this->notice = '';
        $this->closeReject();
    }

    public function selectModule(string $module): void
    {
        $this->moduleFilter = $this->moduleFilter === $module ? '' : $module;
        $this->typeFilter = '';
        $this->selectedIds = [];
        $this->notice = '';
        $this->closeReject();
    }

    public function clearModuleFilter(): void
    {
        $this->moduleFilter = '';
        $this->typeFilter = '';
        $this->selectedIds = [];
        $this->notice = '';
        $this->closeReject();
    }

    public function open(int $requestId): void
    {
        $this->closeReject();
        $this->selectedId = $requestId;
        $this->remarks = '';
        $this->resetErrorBag();
    }

    public function close(): void
    {
        $this->selectedId = null;
        $this->remarks = '';
        $this->resetErrorBag();
    }

    public function approve(ApprovalService $approvals): void
    {
        $this->authorize('approval.act');

        try {
            $request = ApprovalRequest::query()->findOrFail($this->selectedId);
            $approvals->approve($request, auth()->user(), $this->remarks !== '' ? $this->remarks : null);
            $this->notice = 'Approved.';
            $this->close();
        } catch (DomainException $e) {
            $this->notice = $e->getMessage();
        } catch (ModelNotFoundException) {
            $this->notice = 'This change can no longer be applied. The record may already have been removed.';
            $this->close();
        }
    }

    public function reject(ApprovalService $approvals): void
    {
        $this->authorize('approval.act');
        $this->validate([
            'remarks' => ['required', 'string', 'min:1'],
        ]);

        try {
            $request = ApprovalRequest::query()->findOrFail($this->selectedId);
            $approvals->reject($request, auth()->user(), $this->remarks);
            $this->notice = 'Rejected.';
            $this->close();
        } catch (DomainException $e) {
            $this->notice = $e->getMessage();
        } catch (ModelNotFoundException) {
            $this->notice = 'This request is no longer available.';
            $this->close();
        }
    }

    public function cancel(int $requestId, ApprovalService $approvals): void
    {
        $this->authorize('approval.act');
        $request = ApprovalRequest::query()->findOrFail($requestId);
        $approvals->cancel($request, auth()->user());
    }

    public function toggleAll(ApprovalService $approvals): void
    {
        $this->authorize('approval.act');
        $user = auth()->user();
        $waitingIds = $this->filterRequests($approvals->pendingFor($user))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $selected = array_map('intval', $this->selectedIds);
        $allSelected = $waitingIds !== [] && count(array_intersect($selected, $waitingIds)) === count($waitingIds);
        $this->selectedIds = $allSelected ? [] : $waitingIds;
    }

    public function approveSelected(ApprovalService $approvals): void
    {
        $this->authorize('approval.act');

        $ids = $this->uniqueGroupIds($this->selectedIds);

        if ($ids === []) {
            $this->notice = 'Tick at least one row.';

            return;
        }

        $approved = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $request = ApprovalRequest::query()->find($id);

            if ($request === null) {
                $skipped++;

                continue;
            }

            try {
                $approvals->approve($request, auth()->user());
                $approved++;
            } catch (DomainException) {
                $skipped++;
            }
        }

        $this->selectedIds = [];
        $this->notice = "Approved {$approved}, skipped {$skipped}.";
    }

    public function approveRow(int $requestId, ApprovalService $approvals): void
    {
        $this->authorize('approval.act');

        try {
            $request = ApprovalRequest::query()->findOrFail($requestId);
            $approvals->approve($request, auth()->user());
            $this->notice = 'Approved.';
            $this->selectedIds = array_values(array_filter(
                array_map('intval', $this->selectedIds),
                fn (int $id) => $id !== $requestId,
            ));
        } catch (DomainException $e) {
            $this->notice = $e->getMessage();
        } catch (ModelNotFoundException) {
            $this->notice = 'This change can no longer be applied. The record may already have been removed.';
        }
    }

    public function openReject(int $requestId): void
    {
        $this->authorize('approval.act');
        $this->selectedId = null;
        $this->rejectOpen = true;
        $this->rejectIds = [$requestId];
        $this->rejectBulk = false;
        $this->remarks = '';
        $this->resetErrorBag();
    }

    public function openRejectSelected(): void
    {
        $this->authorize('approval.act');

        $ids = $this->uniqueGroupIds($this->selectedIds);

        if ($ids === []) {
            $this->notice = 'Tick at least one row.';

            return;
        }

        $this->selectedId = null;
        $this->rejectOpen = true;
        $this->rejectIds = $ids;
        $this->rejectBulk = true;
        $this->remarks = '';
        $this->resetErrorBag();
    }

    public function closeReject(): void
    {
        $this->rejectOpen = false;
        $this->rejectIds = [];
        $this->rejectBulk = false;
        $this->remarks = '';
        $this->resetErrorBag();
    }

    public function confirmReject(ApprovalService $approvals): void
    {
        $this->authorize('approval.act');
        $this->validate([
            'remarks' => ['required', 'string', 'min:1'],
        ]);

        if (! $this->rejectBulk) {
            $this->rejectOne($approvals);

            return;
        }

        $rejected = 0;
        $skipped = 0;

        foreach ($this->rejectIds as $id) {
            $request = ApprovalRequest::query()->find((int) $id);

            if ($request === null) {
                $skipped++;

                continue;
            }

            try {
                $approvals->reject($request, auth()->user(), $this->remarks);
                $rejected++;
            } catch (DomainException) {
                $skipped++;
            }
        }

        $this->selectedIds = [];
        $this->closeReject();
        $this->notice = "Rejected {$rejected}, skipped {$skipped}.";
    }

    private function rejectOne(ApprovalService $approvals): void
    {
        try {
            $request = ApprovalRequest::query()->findOrFail($this->rejectIds[0] ?? null);
            $approvals->reject($request, auth()->user(), $this->remarks);
            $this->notice = 'Rejected.';
            $this->closeReject();
        } catch (DomainException $e) {
            $this->notice = $e->getMessage();
        } catch (ModelNotFoundException) {
            $this->notice = 'This request is no longer available.';
            $this->closeReject();
        }
    }

    public function render(ApprovalService $approvals): View
    {
        $this->authorize('approval.act');

        $user = auth()->user();
        $revealBankAccount = $user->can('employee.bank.view');
        $canViewCompensation = $user->can('compensation.view');

        $waitingAll = $approvals->pendingFor($user);
        $mineAll = ApprovalRequest::query()
            ->with(['definition', 'company', 'requester', 'employment.person'])
            ->where('requested_by', $user->id)
            ->orderByDesc('requested_at')
            ->orderBy('id')
            ->get();

        $waiting = $this->canonicalRequests($this->filterRequests($waitingAll));
        $mine = $this->canonicalRequests($this->filterRequests($mineAll));

        $selected = $this->selectedId
            ? ApprovalRequest::query()->with(['definition', 'company', 'requester'])->find($this->selectedId)
            : null;

        $hideCompensationPayload = $selected !== null
            && $selected->definition?->code === 'COMPENSATION_CHANGE'
            && ! $user->can('compensation.view');

        $reviewRows = ($selected !== null && ! $hideCompensationPayload)
            ? ApprovalReviewPresenter::rows($selected, $revealBankAccount)
            : [];

        $summaries = [];
        foreach ($waiting->concat($mine)->unique('id') as $request) {
            $summaries[$request->id] = ApprovalReviewPresenter::listSummary(
                $request,
                $revealBankAccount,
                $request->definition?->code === 'COMPENSATION_CHANGE' && ! $canViewCompensation,
            );
        }

        $waitingIds = $waiting->pluck('id')->map(fn ($id) => (int) $id)->all();
        $selectedInts = array_map('intval', $this->selectedIds);
        $allSelected = $waitingIds !== []
            && count(array_intersect($selectedInts, $waitingIds)) === count($waitingIds);

        $displays = [];
        foreach ($waiting->concat($mine)->unique('id') as $request) {
            $displays[$request->id] = $this->listDisplay(
                $request,
                $summaries[$request->id],
                $revealBankAccount,
            );
        }

        $typeOptions = ApprovalDefinition::query()
            ->where('is_active', true)
            ->when($this->moduleFilter !== '', function ($query): void {
                $codes = self::MODULE_CODES[$this->moduleFilter] ?? null;
                if ($codes === null) {
                    $known = array_values(array_unique(array_merge(...array_values(self::MODULE_CODES))));
                    $query->whereNotIn('code', $known);

                    return;
                }

                if ($this->moduleFilter === 'hrm') {
                    $codes = array_merge($codes, ['COMPENSATION_CHANGE']);
                }

                $query->whereIn('code', $codes);
            })
            ->orderBy('name')
            ->get(['code', 'name']);

        $moduleCounts = $this->moduleCounts($this->tab === 'waiting' ? $waitingAll : $mineAll);

        return view('workflow::livewire.my-approvals', [
            'waiting' => $waiting,
            'mine' => $mine,
            'waitingCount' => $this->groupCount($waitingAll),
            'mineCount' => $this->groupCount($mineAll),
            'typeOptions' => $typeOptions,
            'moduleCounts' => $moduleCounts,
            'selected' => $selected,
            'reviewRows' => $reviewRows,
            'hideCompensationPayload' => $hideCompensationPayload,
            'summaries' => $summaries,
            'displays' => $displays,
            'allSelected' => $allSelected,
        ])->layout('components.layouts.app', [
            'title' => 'My approvals',
        ]);
    }

    /**
     * @param  Collection<int, ApprovalRequest>  $requests
     * @return Collection<int, ApprovalRequest>
     */
    private function filterRequests(Collection $requests): Collection
    {
        return $this->filterByType($this->filterByModule($requests));
    }

    /**
     * @param  Collection<int, ApprovalRequest>  $requests
     * @return Collection<int, ApprovalRequest>
     */
    private function canonicalRequests(Collection $requests): Collection
    {
        $seen = [];

        return $requests
            ->filter(function (ApprovalRequest $request) use (&$seen): bool {
                $groupId = (int) $request->groupId();
                if (isset($seen[$groupId])) {
                    return false;
                }

                $seen[$groupId] = true;

                return true;
            })
            ->values();
    }

    /**
     * @param  Collection<int, ApprovalRequest>  $requests
     * @return Collection<int, ApprovalRequest>
     */
    private function filterByModule(Collection $requests): Collection
    {
        if ($this->moduleFilter === '') {
            return $requests;
        }

        return $requests
            ->filter(fn (ApprovalRequest $request) => $this->moduleFor($request) === $this->moduleFilter)
            ->values();
    }

    /**
     * @param  Collection<int, ApprovalRequest>  $requests
     * @return Collection<int, ApprovalRequest>
     */
    private function filterByType(Collection $requests): Collection
    {
        if ($this->typeFilter === '') {
            return $requests;
        }

        return $requests
            ->filter(fn (ApprovalRequest $request) => $request->definition?->code === $this->typeFilter)
            ->values();
    }

    /**
     * @param  Collection<int, ApprovalRequest>  $requests
     * @return array{attendance: int, hrm: int, payroll: int, others: int}
     */
    private function moduleCounts(Collection $requests): array
    {
        $counts = [
            'attendance' => 0,
            'hrm' => 0,
            'payroll' => 0,
            'others' => 0,
        ];

        $seen = [];
        foreach ($requests as $request) {
            $groupId = $request->groupId();
            if (isset($seen[$groupId])) {
                continue;
            }
            $seen[$groupId] = true;
            $counts[$this->moduleFor($request)]++;
        }

        return $counts;
    }

    /**
     * @param  array{employee: string, hidden: ?string, changes: list<array{field: string, old: string, new: string}>}  $summary
     * @return array{employee_no: string, employee_name: string, field: string, old: string, new: string, reason: string, hidden: ?string}
     */
    private function listDisplay(ApprovalRequest $request, array $summary, bool $revealBankAccount): array
    {
        $employment = $request->employment;
        $employeeNo = trim((string) ($employment?->employee_no ?? ''));
        $employeeName = trim((string) (
            $employment?->person?->name_with_initials
            ?? $employment?->person?->displayCallingName()
            ?? ''
        ));

        if ($employeeNo === '' && $employeeName === '' && ($summary['employee'] ?? '—') !== '—') {
            $parts = explode(' · ', (string) $summary['employee'], 2);
            $employeeNo = $parts[0] ?? '';
            $employeeName = $parts[1] ?? ($parts[0] ?? '');
        }

        $hidden = $summary['hidden'] ?? null;
        $field = (string) ($request->field ?: ($summary['changes'][0]['field'] ?? '—'));
        $old = (string) ($request->old_value ?? ($summary['changes'][0]['old'] ?? '—'));
        $new = (string) ($request->new_value ?? ($summary['changes'][0]['new'] ?? '—'));

        if ($hidden !== null) {
            $field = $hidden;
            $old = '—';
            $new = '—';
        } elseif ($field === 'Account no.' && ! $revealBankAccount) {
            $old = $old !== '—' && $old !== '' ? 'Hidden' : $old;
            $new = $new !== '—' && $new !== '' ? 'Hidden' : $new;
        }

        return [
            'employee_no' => $employeeNo !== '' ? $employeeNo : '—',
            'employee_name' => $employeeName !== '' ? $employeeName : '—',
            'field' => $field !== '' ? $field : '—',
            'old' => $old !== '' ? $old : '—',
            'new' => $new !== '' ? $new : '—',
            'reason' => $this->listReason($request),
            'hidden' => $hidden,
        ];
    }

    private function listReason(ApprovalRequest $request): string
    {
        $stored = trim((string) ($request->reason ?? ''));
        if ($stored !== '') {
            return $stored;
        }

        $payload = $request->payload ?? [];
        foreach (['reason', 'remarks', 'change_reason', 'note'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '—';
    }

    /** @param  Collection<int, ApprovalRequest>  $requests */
    private function groupCount(Collection $requests): int
    {
        return $requests->map(fn (ApprovalRequest $request) => $request->groupId())->unique()->count();
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function uniqueGroupIds(array $ids): array
    {
        $groupIds = [];

        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $request = ApprovalRequest::query()->find($id);
            if ($request === null) {
                continue;
            }
            $groupIds[] = $request->groupId();
        }

        return array_values(array_unique($groupIds));
    }

    private function moduleFor(ApprovalRequest $request): string
    {
        $code = $request->definition?->code;
        if ($code === null || $code === '') {
            return 'others';
        }

        if ($code === 'COMPENSATION_CHANGE' && ($request->payload['approval_module'] ?? null) === 'hrm') {
            return 'hrm';
        }

        foreach (self::MODULE_CODES as $module => $codes) {
            if (in_array($code, $codes, true)) {
                return $module;
            }
        }

        return 'others';
    }
}
