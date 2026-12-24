<?php

namespace Modules\Leave\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Exceptions\TimecardLocked;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Services\TimecardService;
use Modules\Attendance\Timecards\WorkDate;
use Modules\Calendar\Models\PayPeriod;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Enums\LedgerEntryKind;
use Modules\Leave\Exceptions\InsufficientLeaveBalance;
use Modules\Leave\Exceptions\InvalidLeaveRequest;
use Modules\Leave\Models\LeaveLedgerEntry;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Workflow\Enums\ApprovalActionType;
use Modules\Workflow\Enums\ApprovalStatus;
use Modules\Workflow\Services\ApprovalService;

final class LeaveService
{
    public function __construct(
        private readonly LeavePolicyService $policies,
        private readonly LeaveBalanceService $balances,
        private readonly ApprovalService $approvals,
        private readonly PayPeriodService $periods,
    ) {}

    /**
     * Leave is HR approved when saved; no approval request is raised.
     *
     * $opts: reason?, covering_employment_id?, approved_by_employment_id?
     */
    public function request(Employment $e, int $leaveTypeId, \DateTimeInterface|string $date, LeavePortion $portion, User $by, array $opts = []): LeaveRequest
    {
        $this->authorizeRequest($by, $e);

        $day = Carbon::parse($date, config('app.timezone'))->toDateString();
        $type = LeaveType::query()->findOrFail($leaveTypeId);
        $this->assertRequestAllowed($e, $type, $day, $portion, $opts);

        $days = $portion === LeavePortion::FULL ? 1.0 : 0.5;
        $period = $this->periodFor($e, $day);
        $this->assertBalanceAvailable($e, $type, $leaveTypeId, $period, $days, $day);

        // TODO Phase 4: requires_document check

        return DB::transaction(function () use ($e, $leaveTypeId, $day, $portion, $days, $by, $opts, $period) {
            $request = LeaveRequest::query()->create([
                'company_id' => $e->company_id,
                'employment_id' => $e->id,
                'leave_type_id' => $leaveTypeId,
                'date' => $day,
                'portion' => $portion,
                'days' => $days,
                'reason' => $opts['reason'] ?? null,
                'covering_employment_id' => $opts['covering_employment_id'] ?? null,
                'approved_by_employment_id' => $opts['approved_by_employment_id'] ?? null,
                'status' => LeaveStatus::APPROVED,
                'approval_request_id' => null,
                'requested_by' => $by->id,
                'decided_at' => now(),
            ]);

            $this->applyApproved($request, $period);

            return $request->fresh();
        });
    }

    /**
     * The same leave for every listed employee over the range. All or nothing.
     *
     * @param  list<int>  $employmentIds
     * @return Collection<int, LeaveRequest>
     */
    public function applyRange(array $employmentIds, int $leaveTypeId, $from, $to, LeavePortion $portion, User $by, array $opts = []): Collection
    {
        if ($employmentIds === []) {
            throw new InvalidLeaveRequest('Choose at least one employee.');
        }

        $fromDate = Carbon::parse($from, config('app.timezone'))->toDateString();
        $toDate = Carbon::parse($to, config('app.timezone'))->toDateString();
        if ($toDate < $fromDate) {
            throw new InvalidLeaveRequest('The date to must be on or after the date from.');
        }
        if ($portion !== LeavePortion::FULL && $fromDate !== $toDate) {
            throw new InvalidLeaveRequest('A half day can only be applied for one date.');
        }

        return DB::transaction(function () use ($employmentIds, $leaveTypeId, $fromDate, $toDate, $portion, $by, $opts) {
            $made = collect();
            foreach (array_values(array_unique($employmentIds)) as $employmentId) {
                $employment = Employment::query()->with('person')->findOrFail($employmentId);
                try {
                    $made = $made->merge(
                        $this->requestRange($employment, $leaveTypeId, $fromDate, $toDate, $by, $opts, [], $portion)
                    );
                } catch (InvalidLeaveRequest|InsufficientLeaveBalance $e) {
                    $who = trim($employment->employee_no.' '.($employment->person?->displayCallingName() ?? ''));

                    throw new InvalidLeaveRequest("{$who}: {$e->getMessage()}");
                }
            }

            return $made;
        });
    }

    /** One request per date, all or nothing. $skipDates: dates to leave out. @return Collection<LeaveRequest> */
    public function requestRange(Employment $e, int $leaveTypeId, $from, $to, User $by, array $opts = [], array $skipDates = [], LeavePortion $portion = LeavePortion::FULL): Collection
    {
        $fromDate = Carbon::parse($from, config('app.timezone'))->startOfDay();
        $toDate = Carbon::parse($to, config('app.timezone'))->startOfDay();
        $skip = collect($skipDates)->map(fn ($d) => Carbon::parse($d)->toDateString())->all();

        $dates = [];
        $cursor = $fromDate->copy();
        while ($cursor->lte($toDate)) {
            $d = $cursor->toDateString();
            if (! in_array($d, $skip, true)) {
                $dates[] = $d;
            }
            $cursor->addDay();
        }

        return DB::transaction(function () use ($e, $leaveTypeId, $dates, $by, $opts, $portion) {
            $made = collect();
            foreach ($dates as $date) {
                $made->push($this->request($e, $leaveTypeId, $date, $portion, $by, $opts));
            }

            return $made;
        });
    }

    /**
     * Update a pending leave that is still waiting for HOD (approval step 1).
     *
     * $opts: reason?, covering_employment_id?, approved_by_employment_id?
     */
    public function updatePending(
        LeaveRequest $r,
        Employment $e,
        int $leaveTypeId,
        \DateTimeInterface|string $date,
        LeavePortion $portion,
        User $by,
        array $opts = [],
    ): LeaveRequest {
        $this->authorizeRequest($by, $e);

        if ($r->status !== LeaveStatus::PENDING) {
            throw new InvalidLeaveRequest('Only pending leave can be edited.');
        }

        $approval = $r->approvalRequest;
        if ($approval === null || $approval->status !== ApprovalStatus::PENDING || (int) $approval->current_step !== 1) {
            throw new InvalidLeaveRequest('This leave can only be edited before HOD approval.');
        }

        $isRequester = (int) $r->requested_by === (int) $by->id;
        if (! $isRequester && ! $by->can('leave.manage')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $day = Carbon::parse($date, config('app.timezone'))->toDateString();
        $type = LeaveType::query()->findOrFail($leaveTypeId);
        $this->assertRequestAllowed($e, $type, $day, $portion, $opts, (int) $r->id);

        $days = $portion === LeavePortion::FULL ? 1.0 : 0.5;
        $period = $this->periodFor($e, $day);
        $this->assertBalanceAvailable($e, $type, $leaveTypeId, $period, $days, $day);

        return DB::transaction(function () use ($r, $e, $leaveTypeId, $day, $portion, $days, $by, $opts, $approval) {
            $employmentChanged = (int) $r->employment_id !== (int) $e->id;

            $r->update([
                'company_id' => $e->company_id,
                'employment_id' => $e->id,
                'leave_type_id' => $leaveTypeId,
                'date' => $day,
                'portion' => $portion,
                'days' => $days,
                'reason' => $opts['reason'] ?? null,
                'covering_employment_id' => $opts['covering_employment_id'] ?? null,
                'approved_by_employment_id' => $opts['approved_by_employment_id'] ?? null,
            ]);

            $payload = [
                'leave_type_id' => $leaveTypeId,
                'date' => $day,
                'portion' => $portion->value,
                'days' => $days,
                'reason' => $opts['reason'] ?? null,
                'approved_by_employment_id' => $opts['approved_by_employment_id'] ?? null,
            ];

            if ($employmentChanged) {
                if ((int) $approval->requested_by === (int) $by->id) {
                    $this->approvals->cancel($approval, $by);
                } else {
                    $approval->update([
                        'status' => ApprovalStatus::CANCELLED,
                        'decided_at' => now(),
                    ]);
                    $this->approvals->syncGroupFromCanonical($approval->fresh());
                }

                $freshApproval = $this->approvals->submit(
                    'LEAVE_REQUEST',
                    (int) $e->company_id,
                    LeaveRequest::class,
                    $r->id,
                    ApprovalActionType::CREATE,
                    $payload,
                    $by,
                    (int) $e->id,
                );
                $r->update(['approval_request_id' => $freshApproval->id]);
            } else {
                $approval->update([
                    'payload' => $payload,
                    'employment_id' => $e->id,
                    'company_id' => $e->company_id,
                ]);
                $this->approvals->rebuildFieldRows($approval->fresh());
                $this->approvals->syncGroupFromCanonical($approval->fresh());
            }

            return $r->fresh(['approvalRequest.definition']);
        });
    }

    public function cancel(LeaveRequest $r, User $by): LeaveRequest
    {
        if ($r->status === LeaveStatus::PENDING) {
            $isRequester = (int) $r->requested_by === (int) $by->id;
            if (! $isRequester && ! $by->can('leave.manage')) {
                throw new AuthorizationException('This action is unauthorized.');
            }

            return DB::transaction(function () use ($r, $by) {
                if ($r->approval_request_id !== null) {
                    $approval = $r->approvalRequest;
                    if ($approval !== null && $approval->status === ApprovalStatus::PENDING) {
                        if ((int) $approval->requested_by === (int) $by->id) {
                            $this->approvals->cancel($approval, $by);
                        } else {
                            $approval->update([
                                'status' => ApprovalStatus::CANCELLED,
                                'decided_at' => now(),
                            ]);
                            $this->approvals->syncGroupFromCanonical($approval->fresh());
                        }
                    }
                }

                $r->update(['status' => LeaveStatus::CANCELLED]);

                return $r->fresh();
            });
        }

        if ($r->status === LeaveStatus::APPROVED) {
            if (! $by->can('leave.manage')) {
                throw new AuthorizationException('This action is unauthorized.');
            }

            $day = Carbon::parse($r->date)->toDateString();
            if ($this->periods->isDateLocked((int) $r->company_id, $day)) {
                throw new InvalidLeaveRequest('That period is closed.');
            }

            return DB::transaction(function () use ($r, $by, $day) {
                $period = $this->periodFor(Employment::query()->findOrFail($r->employment_id), $day);

                LeaveLedgerEntry::query()->create([
                    'employment_id' => $r->employment_id,
                    'leave_type_id' => $r->leave_type_id,
                    'pay_period_id' => $period->id,
                    'kind' => LedgerEntryKind::RESTORED->value,
                    'days' => (float) $r->days,
                    'leave_request_id' => $r->id,
                    'note' => null,
                    'created_by' => $by->id,
                    'created_at' => now(),
                ]);

                $r->update(['status' => LeaveStatus::CANCELLED]);
                $this->recomputeTimecard((int) $r->employment_id, $day);

                return $r->fresh();
            });
        }

        throw new InvalidLeaveRequest('This leave request cannot be cancelled.');
    }

    /**
     * Cancel pending/approved leave for the day when a resolved attendance punch exists.
     * Skips quietly when the pay period is closed.
     */
    public function voidIfAttended(int $employmentId, string $date): ?LeaveRequest
    {
        $day = Carbon::parse($date, config('app.timezone'))->toDateString();

        $leaves = LeaveRequest::withoutGlobalScopes()
            ->where('employment_id', $employmentId)
            ->whereDate('date', $day)
            ->whereIn('status', [LeaveStatus::PENDING, LeaveStatus::APPROVED])
            ->orderBy('id')
            ->get();

        if ($leaves->isEmpty() || ! $this->hasResolvedPunch($employmentId, $day)) {
            return null;
        }

        $last = null;
        foreach ($leaves as $leave) {
            try {
                $last = $this->cancelDueToAttendance($leave);
            } catch (InvalidLeaveRequest) {
                // Period locked — leave stays as-is.
            }
        }

        return $last;
    }

    /** Approved leave days of the employment in the period, grouped: [leave_type_id => days]. */
    public function approvedDays(int $employmentId, PayPeriod $p): array
    {
        $rows = LeaveRequest::withoutGlobalScopes()
            ->where('employment_id', $employmentId)
            ->where('status', LeaveStatus::APPROVED)
            ->whereDate('date', '>=', Carbon::parse($p->start_date)->toDateString())
            ->whereDate('date', '<=', Carbon::parse($p->end_date)->toDateString())
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $id = (int) $row->leave_type_id;
            $grouped[$id] = ($grouped[$id] ?? 0) + (float) $row->days;
        }

        return $grouped;
    }

    public function pendingCount(PayPeriod $p): int
    {
        return LeaveRequest::withoutGlobalScopes()
            ->where('company_id', $p->company_id)
            ->where('status', LeaveStatus::PENDING)
            ->whereDate('date', '>=', Carbon::parse($p->start_date)->toDateString())
            ->whereDate('date', '<=', Carbon::parse($p->end_date)->toDateString())
            ->count();
    }

    public function markApproved(LeaveRequest $request): LeaveRequest
    {
        $day = Carbon::parse($request->date)->toDateString();
        $employment = Employment::query()->findOrFail($request->employment_id);
        $period = $this->periodFor($employment, $day);
        $type = LeaveType::query()->findOrFail($request->leave_type_id);

        if ($this->periods->isDateLocked((int) $request->company_id, $day)) {
            throw new InvalidLeaveRequest('That period is closed.');
        }

        if ($type->enforce_balance && $this->policies->resolve($employment, (int) $request->leave_type_id, $day) !== null) {
            // On approval, check ledger balance (not available): other PENDING holds must not block this grant.
            $balance = $this->balances->balance($employment, (int) $request->leave_type_id, $period);
            if ((float) $request->days > $balance) {
                throw new InvalidLeaveRequest("Insufficient leave balance. Available: {$balance}.");
            }
        }

        return DB::transaction(function () use ($request, $period) {
            $request->update([
                'status' => LeaveStatus::APPROVED,
                'decided_at' => now(),
            ]);

            $this->applyApproved($request->fresh(), $period);

            return $request->fresh();
        });
    }

    public function markRejected(LeaveRequest $request): LeaveRequest
    {
        $request->update([
            'status' => LeaveStatus::REJECTED,
            'decided_at' => now(),
        ]);

        return $request->fresh();
    }

    private function applyApproved(LeaveRequest $request, PayPeriod $period): void
    {
        LeaveLedgerEntry::query()->create([
            'employment_id' => $request->employment_id,
            'leave_type_id' => $request->leave_type_id,
            'pay_period_id' => $period->id,
            'kind' => LedgerEntryKind::TAKEN->value,
            'days' => -1 * (float) $request->days,
            'leave_request_id' => $request->id,
            'note' => null,
            'created_by' => null,
            'created_at' => now(),
        ]);

        $this->recomputeTimecard((int) $request->employment_id, Carbon::parse($request->date)->toDateString());
    }

    private function cancelDueToAttendance(LeaveRequest $r): LeaveRequest
    {
        if ($r->status === LeaveStatus::PENDING) {
            return DB::transaction(function () use ($r) {
                if ($r->approval_request_id !== null) {
                    $approval = $r->approvalRequest;
                    if ($approval !== null && $approval->status === ApprovalStatus::PENDING) {
                        $approval->update([
                            'status' => ApprovalStatus::CANCELLED,
                            'decided_at' => now(),
                        ]);
                        $this->approvals->syncGroupFromCanonical($approval->fresh());
                    }
                }

                $r->update(['status' => LeaveStatus::CANCELLED]);

                return $r->fresh();
            });
        }

        if ($r->status === LeaveStatus::APPROVED) {
            $day = Carbon::parse($r->date)->toDateString();
            if ($this->periods->isDateLocked((int) $r->company_id, $day)) {
                throw new InvalidLeaveRequest('That period is closed.');
            }

            return DB::transaction(function () use ($r, $day) {
                $period = $this->periodFor(Employment::query()->findOrFail($r->employment_id), $day);

                LeaveLedgerEntry::query()->create([
                    'employment_id' => $r->employment_id,
                    'leave_type_id' => $r->leave_type_id,
                    'pay_period_id' => $period->id,
                    'kind' => LedgerEntryKind::RESTORED->value,
                    'days' => (float) $r->days,
                    'leave_request_id' => $r->id,
                    'note' => 'Cancelled — attendance punch recorded',
                    'created_by' => null,
                    'created_at' => now(),
                ]);

                $r->update(['status' => LeaveStatus::CANCELLED]);
                $this->recomputeTimecard((int) $r->employment_id, $day);

                return $r->fresh();
            });
        }

        throw new InvalidLeaveRequest('This leave request cannot be cancelled.');
    }

    private function hasResolvedPunch(int $employmentId, string $day): bool
    {
        [$from, $to] = WorkDate::window($day);

        return Punch::query()
            ->where('employment_id', $employmentId)
            ->where('resolution', PunchResolution::RESOLVED)
            ->where('punched_at', '>=', $from->format('Y-m-d H:i:s'))
            ->where('punched_at', '<', $to->format('Y-m-d H:i:s'))
            ->exists();
    }

    private function recomputeTimecard(int $employmentId, string $day): void
    {
        try {
            app(TimecardService::class)->compute($employmentId, $day);
        } catch (TimecardLocked) {
            // unlocked only
        }
    }

    private function authorizeRequest(User $by, Employment $e): void
    {
        if (! $by->can('leave.request') && ! $by->can('leave.manage')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        if (! $this->canAccessCompany($by, (int) $e->company_id)) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }

    private function canAccessCompany(User $by, int $companyId): bool
    {
        if ($by->all_companies) {
            return true;
        }

        return $by->companies()->where('companies.id', $companyId)->exists();
    }

    /** Balance is enforced only when a leave policy covers the employee on that date. */
    private function assertBalanceAvailable(
        Employment $e,
        LeaveType $type,
        int $leaveTypeId,
        PayPeriod $period,
        float $days,
        string $day,
    ): void {
        if (! $type->enforce_balance) {
            return;
        }

        if ($this->policies->resolve($e, $leaveTypeId, $day) === null) {
            return;
        }

        $available = $this->balances->available($e, $leaveTypeId, $period);
        if ($days > $available) {
            throw new InsufficientLeaveBalance("Insufficient leave balance. Available: {$available}.");
        }
    }

    private function assertRequestAllowed(
        Employment $e,
        LeaveType $type,
        string $day,
        LeavePortion $portion,
        array $opts,
        ?int $excludeLeaveRequestId = null,
    ): void {
        if (! $type->is_active) {
            throw new InvalidLeaveRequest('This leave type is not active.');
        }

        if ($portion !== LeavePortion::FULL && ! $type->allows_half_day) {
            throw new InvalidLeaveRequest('This leave type does not allow half days.');
        }

        $hire = Carbon::parse($e->hire_date)->toDateString();
        $exit = $e->exit_date !== null ? Carbon::parse($e->exit_date)->toDateString() : null;
        $maxAhead = Carbon::now(config('app.timezone'))->addDays(90)->toDateString();

        if ($day < $hire) {
            throw new InvalidLeaveRequest('The date is before the hire date.');
        }
        if ($exit !== null && $day > $exit) {
            throw new InvalidLeaveRequest('The date is after the exit date.');
        }
        if ($day > $maxAhead) {
            throw new InvalidLeaveRequest('The date is more than 90 days ahead.');
        }

        if ($this->periods->isDateLocked((int) $e->company_id, $day)) {
            throw new InvalidLeaveRequest('That period is closed.');
        }

        $this->assertNoOverlap($e, $day, $portion, $excludeLeaveRequestId);

        if (array_key_exists('covering_employment_id', $opts) && $opts['covering_employment_id'] !== null) {
            $coverId = (int) $opts['covering_employment_id'];
            if ($coverId === (int) $e->id) {
                throw new InvalidLeaveRequest('The covering person cannot be the employee themself.');
            }
            $cover = Employment::query()->find($coverId);
            if ($cover === null || $cover->status !== EmploymentStatus::ACTIVE) {
                throw new InvalidLeaveRequest('The covering person is not active.');
            }
            if ((int) $cover->company_id !== (int) $e->company_id) {
                throw new InvalidLeaveRequest('The covering person must be in the same company.');
            }
        }

        if (array_key_exists('approved_by_employment_id', $opts) && $opts['approved_by_employment_id'] !== null) {
            $approverId = (int) $opts['approved_by_employment_id'];
            if ($approverId === (int) $e->id) {
                throw new InvalidLeaveRequest('The leave approved by employee cannot be the employee themself.');
            }
            $approver = Employment::query()->find($approverId);
            if ($approver === null || $approver->status !== EmploymentStatus::ACTIVE) {
                throw new InvalidLeaveRequest('The leave approved by employee is not active.');
            }
            if ((int) $approver->company_id !== (int) $e->company_id) {
                throw new InvalidLeaveRequest('The leave approved by employee must be in the same company.');
            }
        }
    }

    private function assertNoOverlap(Employment $e, string $day, LeavePortion $portion, ?int $excludeLeaveRequestId = null): void
    {
        $existing = LeaveRequest::withoutGlobalScopes()
            ->where('employment_id', $e->id)
            ->whereDate('date', $day)
            ->whereIn('status', [LeaveStatus::PENDING, LeaveStatus::APPROVED])
            ->when($excludeLeaveRequestId !== null, fn ($q) => $q->whereKeyNot($excludeLeaveRequestId))
            ->get();

        foreach ($existing as $row) {
            if ($portion === LeavePortion::FULL || $row->portion === LeavePortion::FULL) {
                throw new InvalidLeaveRequest('This overlaps another leave request on that date.');
            }
            if ($portion === $row->portion) {
                throw new InvalidLeaveRequest('This overlaps another leave request on that date.');
            }
        }
    }

    private function periodFor(Employment $e, string $day): PayPeriod
    {
        $company = $e->company;
        $carbon = Carbon::parse($day, config('app.timezone'));

        return $this->periods->ensure($company, (int) $carbon->year, (int) $carbon->month);
    }
}
