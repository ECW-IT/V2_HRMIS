<?php

namespace Modules\Workflow\Services;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Models\LeaveRequest;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\OrgUnit;
use Modules\Payroll\Models\Loan;
use Modules\Payroll\Models\PayRunOverride;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Workflow\Contracts\AppliesApproval;
use Modules\Workflow\Enums\ApprovalActionType;
use Modules\Workflow\Enums\ApprovalStatus;
use Modules\Workflow\Enums\ApproverType;
use Modules\Workflow\Enums\Decision;
use Modules\Workflow\Exceptions\NotAllowedToAct;
use Modules\Workflow\Exceptions\RequestAlreadyDecided;
use Modules\Workflow\Models\ApprovalDefinition;
use Modules\Workflow\Models\ApprovalDefinitionStep;
use Modules\Workflow\Models\ApprovalRequest;
use Modules\Workflow\Support\ApprovalReviewPresenter;

final class ApprovalService
{
    /** @var array<string, class-string<AppliesApproval>> */
    private static array $handlers = [];

    public static function registerHandler(string $definitionCode, string $handlerClass): void
    {
        self::$handlers[$definitionCode] = $handlerClass;
    }

    public function submit(
        string $definitionCode,
        int $companyId,
        string $subjectType,
        ?int $subjectId,
        ApprovalActionType $action,
        array $payload,
        User $by,
        ?int $employmentId = null,
    ): ApprovalRequest {
        $definition = ApprovalDefinition::query()->where('code', $definitionCode)->first();

        if ($definition === null || ! $definition->is_active) {
            throw new \InvalidArgumentException('Unknown or inactive approval definition.');
        }

        return DB::transaction(function () use ($definition, $companyId, $subjectType, $subjectId, $action, $payload, $by, $employmentId) {
            $steps = $definition->steps()->orderBy('sequence')->get();
            $resolvedEmploymentId = $this->resolveEmploymentId($employmentId, $subjectType, $subjectId, $payload);

            $request = ApprovalRequest::query()->create([
                'approval_definition_id' => $definition->id,
                'company_id' => $companyId,
                'employment_id' => $resolvedEmploymentId,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'action' => $action,
                'payload' => $payload,
                'status' => ApprovalStatus::PENDING,
                'current_step' => 1,
                'requested_by' => $by->id,
                'requested_at' => now(),
                'decided_at' => null,
            ]);

            $request->update(['group_id' => $request->id]);
            $this->writeFieldRows($request->fresh(['definition']));

            if ($steps->isEmpty()) {
                $this->applyHandler($request->fresh(['definition']));
                $this->updateGroup($request, [
                    'status' => ApprovalStatus::APPROVED,
                    'decided_at' => now(),
                    'approved_by' => $by->id,
                ]);

                return $request->fresh();
            }

            return $this->advancePastUnresolvableManagerSteps($request->fresh());
        });
    }

    public function approve(ApprovalRequest $request, User $by, ?string $remarks = null): ApprovalRequest
    {
        $request = $request->canonicalRequest();

        if ($request->status !== ApprovalStatus::PENDING) {
            throw new RequestAlreadyDecided('This request has already been decided.');
        }

        if (! $this->canAct($request, $by)) {
            throw new NotAllowedToAct('You are not allowed to act on this request.');
        }

        return DB::transaction(function () use ($request, $by, $remarks) {
            $request = $this->lockCanonical($request);

            if ($request->status !== ApprovalStatus::PENDING) {
                throw new RequestAlreadyDecided('This request has already been decided.');
            }

            if (! $this->canAct($request, $by)) {
                throw new NotAllowedToAct('You are not allowed to act on this request.');
            }

            $request->actions()->create([
                'step' => $request->current_step,
                'user_id' => $by->id,
                'decision' => Decision::APPROVED,
                'remarks' => $remarks,
                'acted_at' => now(),
            ]);

            $maxStep = $request->definition->steps()->max('sequence') ?? 0;

            if ($request->current_step < $maxStep) {
                $this->updateGroup($request, ['current_step' => $request->current_step + 1]);

                return $this->advancePastUnresolvableManagerSteps($request->fresh());
            }

            $this->applyHandler($request);
            $this->updateGroup($request, [
                'status' => ApprovalStatus::APPROVED,
                'decided_at' => now(),
                'approved_by' => $by->id,
            ]);

            return $request->fresh();
        });
    }

    public function reject(ApprovalRequest $request, User $by, string $remarks): ApprovalRequest
    {
        $request = $request->canonicalRequest();

        if ($request->status !== ApprovalStatus::PENDING) {
            throw new RequestAlreadyDecided('This request has already been decided.');
        }

        if (! $this->canAct($request, $by)) {
            throw new NotAllowedToAct('You are not allowed to act on this request.');
        }

        if (trim($remarks) === '') {
            throw new \InvalidArgumentException('Remarks are required to reject a request.');
        }

        return DB::transaction(function () use ($request, $by, $remarks) {
            $request = $this->lockCanonical($request);

            if ($request->status !== ApprovalStatus::PENDING) {
                throw new RequestAlreadyDecided('This request has already been decided.');
            }

            if (! $this->canAct($request, $by)) {
                throw new NotAllowedToAct('You are not allowed to act on this request.');
            }

            $request->actions()->create([
                'step' => $request->current_step,
                'user_id' => $by->id,
                'decision' => Decision::REJECTED,
                'remarks' => $remarks,
                'acted_at' => now(),
            ]);

            $this->updateGroup($request, [
                'status' => ApprovalStatus::REJECTED,
                'decided_at' => now(),
                'approved_by' => $by->id,
            ]);

            return $request->fresh();
        });
    }

    public function cancel(ApprovalRequest $request, User $by): ApprovalRequest
    {
        $request = $request->canonicalRequest();

        return DB::transaction(function () use ($request, $by) {
            $request = $this->lockCanonical($request);

            if ($request->status !== ApprovalStatus::PENDING || (int) $request->requested_by !== (int) $by->id) {
                throw new NotAllowedToAct('Only the requester can cancel a pending request.');
            }

            $this->updateGroup($request, [
                'status' => ApprovalStatus::CANCELLED,
                'decided_at' => now(),
            ]);

            return $request->fresh();
        });
    }

    public function rebuildFieldRows(ApprovalRequest $request): void
    {
        $canonical = $request->canonicalRequest()->fresh(['definition']);

        ApprovalRequest::query()
            ->where('group_id', $canonical->groupId())
            ->where('id', '!=', $canonical->id)
            ->delete();

        $this->writeFieldRows($canonical);
    }

    public function syncGroupFromCanonical(ApprovalRequest $request): void
    {
        $canonical = $request->canonicalRequest()->fresh();

        $this->updateGroup($canonical, [
            'payload' => $canonical->payload,
            'employment_id' => $canonical->employment_id,
            'company_id' => $canonical->company_id,
            'status' => $canonical->status,
            'current_step' => $canonical->current_step,
            'decided_at' => $canonical->decided_at,
            'approved_by' => $canonical->approved_by,
            'reason' => $canonical->reason,
        ]);
    }

    public function canAct(ApprovalRequest $request, User $user): bool
    {
        if ($request->status !== ApprovalStatus::PENDING) {
            return false;
        }

        if (! in_array((int) $request->company_id, $this->permittedCompanyIds($user), true)) {
            return false;
        }

        return $user->can('approval.act');
    }

    /** PENDING requests the user can act on now, within their company scope. */
    public function pendingFor(User $user): Collection
    {
        $companyIds = $this->permittedCompanyIds($user);

        return ApprovalRequest::query()
            ->with(['definition', 'requester', 'company', 'employment.person'])
            ->where('status', ApprovalStatus::PENDING)
            ->whereIn('company_id', $companyIds)
            ->orderByDesc('requested_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (ApprovalRequest $request) => $this->canAct($request, $user))
            ->values();
    }

    public function backfillFieldRows(): int
    {
        $updated = 0;

        ApprovalRequest::query()
            ->orderBy('id')
            ->each(function (ApprovalRequest $request) use (&$updated): void {
                if ($request->group_id === null) {
                    $request->update(['group_id' => $request->id]);
                    $request = $request->fresh();
                }

                if (! $request->isCanonical()) {
                    return;
                }

                $hasSiblings = ApprovalRequest::query()
                    ->where('group_id', $request->groupId())
                    ->where('id', '!=', $request->id)
                    ->exists();

                if ($request->field !== null && $request->field !== '' && $hasSiblings) {
                    return;
                }

                if ($request->field !== null && $request->field !== '' && ! $hasSiblings) {
                    $lines = $this->changeLines($request);
                    if (count($lines) <= 1) {
                        return;
                    }
                }

                $this->rebuildFieldRows($request);
                $updated++;
            });

        return $updated;
    }

    private function advancePastUnresolvableManagerSteps(ApprovalRequest $request): ApprovalRequest
    {
        $request = $request->canonicalRequest();

        while ($request->status === ApprovalStatus::PENDING) {
            $step = $request->definition->steps()
                ->where('sequence', $request->current_step)
                ->first();

            if ($step === null || $step->approver_type !== ApproverType::MANAGER) {
                break;
            }

            if ($this->resolveManagerApproverUserId($request) !== null) {
                break;
            }

            $request->actions()->create([
                'step' => $request->current_step,
                'user_id' => null,
                'decision' => Decision::APPROVED,
                'remarks' => 'No manager with a user account — step skipped',
                'acted_at' => now(),
            ]);

            $maxStep = $request->definition->steps()->max('sequence') ?? 0;

            if ($request->current_step < $maxStep) {
                $this->updateGroup($request, ['current_step' => $request->current_step + 1]);
                $request = $request->fresh();

                continue;
            }

            $this->applyHandler($request);
            $this->updateGroup($request, [
                'status' => ApprovalStatus::APPROVED,
                'decided_at' => now(),
            ]);

            break;
        }

        return $request->fresh();
    }

    private function resolveManagerApproverUserId(ApprovalRequest $request): ?int
    {
        if ($request->employment_id === null) {
            return null;
        }

        $employment = Employment::query()->find($request->employment_id);
        if ($employment === null) {
            return null;
        }

        $today = Carbon::now(config('app.timezone'))->toDateString();
        $assignment = $employment->assignmentOn($today);

        $candidates = [];

        if ($request->subject_type === 'Modules\\Leave\\Models\\LeaveRequest' && $request->subject_id) {
            $approvedByEmploymentId = DB::table('leave_requests')
                ->where('id', $request->subject_id)
                ->value('approved_by_employment_id');
            if ($approvedByEmploymentId !== null) {
                $candidates[] = (int) $approvedByEmploymentId;
            }
        }

        if ($assignment?->manager_employment_id) {
            $candidates[] = (int) $assignment->manager_employment_id;
        }

        $orgUnitId = $assignment?->org_unit_id;
        while ($orgUnitId !== null) {
            $unit = OrgUnit::query()->find($orgUnitId);
            if ($unit === null) {
                break;
            }
            if ($unit->head_employment_id) {
                $candidates[] = (int) $unit->head_employment_id;
            }
            $orgUnitId = $unit->parent_id;
        }

        foreach (array_unique($candidates) as $managerEmploymentId) {
            if ($managerEmploymentId === (int) $employment->id) {
                continue;
            }

            $manager = Employment::query()->find($managerEmploymentId);
            if ($manager === null || $manager->status !== EmploymentStatus::ACTIVE) {
                continue;
            }

            $user = User::query()
                ->where('person_id', $manager->person_id)
                ->where('is_active', true)
                ->first();

            if ($user !== null) {
                return (int) $user->id;
            }
        }

        return null;
    }

    private function applyHandler(ApprovalRequest $request): void
    {
        $code = $request->definition->code;
        $handlerClass = self::$handlers[$code] ?? null;

        if ($handlerClass === null) {
            throw new \LogicException("No approval handler registered for [{$code}].");
        }

        /** @var AppliesApproval $handler */
        $handler = app($handlerClass);

        AuditLogger::withReason("Approved request #{$request->id}", function () use ($handler, $request) {
            $handler->apply($request);
        });
    }

    private function userMatchesStep(User $user, ApprovalDefinitionStep $step, ApprovalRequest $request): bool
    {
        return match ($step->approver_type) {
            ApproverType::ROLE => $user->hasRole((string) $step->approver_ref),
            ApproverType::USER => (string) $user->id === (string) $step->approver_ref,
            ApproverType::MANAGER => $this->resolveManagerApproverUserId($request) === (int) $user->id,
            ApproverType::PERMISSION => $user->can((string) $step->approver_ref),
        };
    }

    /** @return list<int> */
    private function permittedCompanyIds(User $user): array
    {
        if ($user->all_companies) {
            return Company::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $user->companies()
            ->where('companies.is_active', true)
            ->orderBy('companies.id')
            ->pluck('companies.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function lockCanonical(ApprovalRequest $request): ApprovalRequest
    {
        $canonical = $request->canonicalRequest();

        ApprovalRequest::query()
            ->where('group_id', $canonical->groupId())
            ->lockForUpdate()
            ->get();

        return ApprovalRequest::query()->whereKey($canonical->id)->firstOrFail();
    }

    /** @param  array<string, mixed>  $attributes */
    private function updateGroup(ApprovalRequest $canonical, array $attributes): void
    {
        $canonical->update($attributes);

        $siblingAttributes = $attributes;
        if (array_key_exists('payload', $siblingAttributes) && is_array($siblingAttributes['payload'])) {
            $siblingAttributes['payload'] = json_encode($siblingAttributes['payload']);
        }
        if (array_key_exists('status', $siblingAttributes) && $siblingAttributes['status'] instanceof ApprovalStatus) {
            $siblingAttributes['status'] = $siblingAttributes['status']->value;
        }

        ApprovalRequest::query()
            ->where('group_id', $canonical->groupId())
            ->where('id', '!=', $canonical->id)
            ->update($siblingAttributes);
    }

    private function writeFieldRows(ApprovalRequest $canonical): void
    {
        $canonical->loadMissing('definition');
        $lines = $this->changeLines($canonical);
        $reason = $this->reasonFromPayload($canonical->payload ?? []);

        $first = $lines[0];
        $canonical->update([
            'field' => $first['field'],
            'old_value' => $first['old'],
            'new_value' => $first['new'],
            'reason' => $reason,
        ]);

        foreach (array_slice($lines, 1) as $line) {
            $sibling = $canonical->replicate();
            $sibling->group_id = $canonical->groupId();
            $sibling->field = $line['field'];
            $sibling->old_value = $line['old'];
            $sibling->new_value = $line['new'];
            $sibling->reason = $reason;
            $sibling->save();
        }
    }

    /**
     * @return list<array{field: string, old: string, new: string}>
     */
    private function changeLines(ApprovalRequest $request): array
    {
        $summary = ApprovalReviewPresenter::listSummary($request, true, false);
        $lines = [];

        foreach ($summary['changes'] as $change) {
            $lines[] = [
                'field' => mb_substr((string) $change['field'], 0, 150),
                'old' => (string) $change['old'],
                'new' => (string) $change['new'],
            ];
        }

        if ($lines !== []) {
            return $lines;
        }

        $field = (string) ($request->definition?->name ?: 'Change');

        return [[
            'field' => mb_substr($field, 0, 150),
            'old' => '—',
            'new' => '—',
        ]];
    }

    /** @param  array<string, mixed>  $payload */
    private function reasonFromPayload(array $payload): ?string
    {
        foreach (['reason', 'remarks', 'change_reason', 'note'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return mb_substr(trim($value), 0, 255);
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $payload */
    private function resolveEmploymentId(?int $employmentId, string $subjectType, ?int $subjectId, array $payload): ?int
    {
        if ($employmentId !== null) {
            return $employmentId;
        }

        if ($subjectType === Employment::class && $subjectId !== null) {
            return $subjectId;
        }

        if (isset($payload['employment_id']) && is_numeric($payload['employment_id'])) {
            return (int) $payload['employment_id'];
        }

        if ($subjectId === null) {
            return null;
        }

        $fromSubject = match ($subjectType) {
            LeaveRequest::class => LeaveRequest::query()->whereKey($subjectId)->value('employment_id'),
            AttendanceAdjustment::class => AttendanceAdjustment::query()->whereKey($subjectId)->value('employment_id'),
            SalaryAdvance::class => SalaryAdvance::query()->whereKey($subjectId)->value('employment_id'),
            Loan::class => Loan::query()->whereKey($subjectId)->value('employment_id'),
            PayRunOverride::class => PayRunOverride::query()->whereKey($subjectId)->value('employment_id'),
            default => null,
        };

        return $fromSubject !== null ? (int) $fromSubject : null;
    }
}
