<?php

namespace Modules\Attendance\Services;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Exceptions\AttendanceNotActive;
use Modules\Attendance\Exceptions\InvalidAdjustment;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Timecards\WorkDate;
use Modules\Calendar\Enums\PeriodStatus;
use Modules\Calendar\Models\PayPeriod;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\Workflow\Enums\ApprovalActionType;
use Modules\Workflow\Enums\ApprovalStatus;
use Modules\Workflow\Services\ApprovalService;

final class AdjustmentService
{
    private bool $deferMoveSummaries = false;

    /** @var array<int, PayPeriod> */
    private array $deferredMovePeriods = [];

    public function __construct(private readonly ApprovalService $approvals) {}

    public function movePunch(Punch $punch, string $targetDate, User $by, string $reason = 'Next-day out punch moved to previous work day'): AttendanceAdjustment
    {
        return DB::transaction(function () use ($punch, $targetDate, $by, $reason): AttendanceAdjustment {
            $locked = Punch::query()->whereKey($punch->id)->lockForUpdate()->firstOrFail();
            if ($locked->employment_id !== null) {
                $this->authorize($by, Employment::query()->findOrFail($locked->employment_id));
            }
            $employment = $this->validateMove($locked, $targetDate);
            $this->assertReason($reason);

            $at = CarbonImmutable::parse($locked->punched_at, config('app.timezone'));

            return $this->createAdjustment(
                $employment,
                $targetDate,
                AdjustmentType::MOVE_PUNCH,
                $at->format('Y-m-d H:i:s'),
                (int) $locked->id,
                $reason,
                $by,
                false,
                $at->format('Y-m-d H:i:s'),
            );
        });
    }

    /**
     * Move several punches and refresh each affected summary once.
     *
     * @param  list<array{punch_id: int, target_date: string}>  $moves
     * @return array{moved: int, pending: int, errors: list<string>}
     */
    public function movePunches(array $moves, User $by): array
    {
        $moved = 0;
        $pending = 0;
        $errors = [];
        $this->deferMoveSummaries = true;
        $this->deferredMovePeriods = [];

        try {
            foreach ($moves as $move) {
                try {
                    $punch = Punch::query()->find($move['punch_id']);
                    if ($punch === null) {
                        throw new InvalidAdjustment('The selected punch was not found.');
                    }
                    $adjustment = $this->movePunch($punch, $move['target_date'], $by);
                    if ($adjustment->status === AdjustmentStatus::PENDING) {
                        $pending++;
                    } else {
                        $moved++;
                    }
                } catch (DomainException $e) {
                    $label = isset($punch) && $punch !== null
                        ? (string) ($punch->employment?->employee_no ?? '')
                        : '';
                    $errors[] = trim($label.' '.$e->getMessage());
                }
            }

            $periods = $this->deferredMovePeriods;
        } finally {
            $this->deferMoveSummaries = false;
            $this->deferredMovePeriods = [];
        }

        foreach ($periods as $period) {
            app(PeriodCloseService::class)->snapshotCurrentSummaries($period);
        }

        return ['moved' => $moved, 'pending' => $pending, 'errors' => $errors];
    }

    public function undoMove(AttendanceAdjustment $move, User $by): AttendanceAdjustment
    {
        return DB::transaction(function () use ($move, $by): AttendanceAdjustment {
            $a = AttendanceAdjustment::query()->whereKey($move->id)->lockForUpdate()->firstOrFail();
            if ($a->type !== AdjustmentType::MOVE_PUNCH) {
                throw new InvalidAdjustment('This adjustment is not a moved punch.');
            }

            $employment = Employment::query()->findOrFail($a->employment_id);
            $this->authorize($by, $employment);

            if ($a->status === AdjustmentStatus::PENDING) {
                return $this->cancel($a, $by);
            }

            if ($a->status !== AdjustmentStatus::APPROVED) {
                throw new InvalidAdjustment('This move cannot be undone.');
            }

            $this->assertMovePeriodsOpen($a);

            if ($by->can('attendance.adjust.direct')) {
                return $this->cancel($a, $by);
            }

            $exists = AttendanceAdjustment::withoutGlobalScopes()
                ->where('punch_id', $a->punch_id)
                ->where('type', AdjustmentType::UNDO_MOVE)
                ->where('status', AdjustmentStatus::PENDING)
                ->exists();
            if ($exists) {
                throw new InvalidAdjustment('An undo request is already waiting for approval.');
            }

            $at = CarbonImmutable::parse($a->punched_at, config('app.timezone'));

            return $this->createAdjustment(
                $employment,
                Carbon::parse($a->work_date)->toDateString(),
                AdjustmentType::UNDO_MOVE,
                $at->format('Y-m-d H:i:s'),
                (int) $a->punch_id,
                'Undo move of next-day out punch',
                $by,
                true,
                $at->format('Y-m-d H:i:s'),
                (int) $a->id,
            );
        });
    }

    private function validateMove(Punch $punch, string $targetDate, ?int $ignoreAdjustmentId = null): Employment
    {
        if ($punch->resolution !== PunchResolution::RESOLVED || $punch->employment_id === null) {
            throw new InvalidAdjustment('Only a resolved punch can be moved.');
        }

        $employment = Employment::query()->findOrFail($punch->employment_id);
        $at = CarbonImmutable::parse($punch->punched_at, config('app.timezone'))->timezone(config('app.timezone'));
        $previous = $at->startOfDay()->subDay()->toDateString();

        if ($targetDate !== $previous) {
            throw new InvalidAdjustment('The work date must be the day before the punch date.');
        }

        if ($at->hour >= 12) {
            throw new InvalidAdjustment('Only a morning punch can be moved to the previous day.');
        }

        $original = WorkDate::of($at);
        if ($original === $targetDate) {
            throw new InvalidAdjustment('This punch already belongs to the previous work day.');
        }

        $this->assertAttendanceActive($employment, $targetDate);
        $this->assertWorkDateAllowed($employment, $targetDate, $at);
        $this->assertMoveDateOpen((int) $employment->company_id, $targetDate);
        $this->assertMoveDateOpen((int) $employment->company_id, $original);

        $conflict = AttendanceAdjustment::withoutGlobalScopes()
            ->where('punch_id', $punch->id)
            ->whereIn('type', [AdjustmentType::VOID_PUNCH, AdjustmentType::CHANGE_PUNCH, AdjustmentType::MOVE_PUNCH])
            ->whereIn('status', [AdjustmentStatus::PENDING, AdjustmentStatus::APPROVED])
            ->when($ignoreAdjustmentId !== null, fn ($q) => $q->whereKeyNot($ignoreAdjustmentId))
            ->exists();

        if ($conflict) {
            throw new InvalidAdjustment('This punch already has a move, void, or change adjustment.');
        }

        $earlier = false;
        foreach (app(TimecardService::class)->effectivePunches((int) $employment->id, $targetDate) as $time) {
            if ($time->lt($at)) {
                $earlier = true;
                break;
            }
        }
        if (! $earlier) {
            throw new InvalidAdjustment('The previous work day has no earlier punch.');
        }

        return $employment;
    }

    private function assertMoveDateOpen(int $companyId, string $date): void
    {
        $closed = PayPeriod::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->where('status', PeriodStatus::CLOSED)
            ->exists();

        if ($closed || app(PayPeriodService::class)->isDateLocked($companyId, $date)) {
            throw new InvalidAdjustment('That period is closed.');
        }
    }

    /** @return array{0: string, 1: string} Target work date and original work date. */
    private function moveDates(AttendanceAdjustment $a): array
    {
        $at = CarbonImmutable::parse($a->punched_at, config('app.timezone'));

        return [Carbon::parse($a->work_date)->toDateString(), WorkDate::of($at)];
    }

    private function assertMovePeriodsOpen(AttendanceAdjustment $a): void
    {
        foreach ($this->moveDates($a) as $date) {
            $this->assertMoveDateOpen((int) $a->company_id, $date);
        }
    }

    private function recomputeMove(AttendanceAdjustment $a): void
    {
        $refresh = [];

        foreach (array_unique($this->moveDates($a)) as $date) {
            app(TimecardService::class)->compute((int) $a->employment_id, $date);

            $periods = PayPeriod::query()
                ->where('company_id', $a->company_id)
                ->whereDate('start_date', '<=', $date)
                ->whereDate('end_date', '>=', $date)
                ->where('status', PeriodStatus::OPEN)
                ->get();

            foreach ($periods as $period) {
                if (! PeriodTimeSummary::query()->where('pay_period_id', $period->id)->exists()) {
                    continue;
                }
                $refresh[(int) $period->id] = $period;
            }
        }

        foreach ($refresh as $id => $period) {
            if ($this->deferMoveSummaries) {
                $this->deferredMovePeriods[$id] = $period;
            } else {
                app(PeriodCloseService::class)->snapshotCurrentSummaries($period);
            }
        }
    }

    public function addPunch(
        Employment $e,
        \DateTimeInterface|string $punchedAt,
        string $reason,
        User $by,
        bool $requireApproval = false,
    ): AttendanceAdjustment {
        $this->authorize($by, $e);
        $this->assertReason($reason);

        $at = CarbonImmutable::parse($punchedAt, config('app.timezone'));
        $workDate = WorkDate::of($at);
        $this->assertAttendanceActive($e, $workDate);
        $this->assertWorkDateAllowed($e, $workDate, $at);
        $this->assertNoDuplicateAdd((int) $e->id, $at);

        return $this->createAdjustment(
            $e,
            $workDate,
            AdjustmentType::ADD_PUNCH,
            $at->format('Y-m-d H:i:s'),
            null,
            $reason,
            $by,
            $requireApproval,
        );
    }

    public function voidPunch(Punch $punch, string $reason, User $by, bool $requireApproval = false): AttendanceAdjustment
    {
        if ($punch->resolution !== PunchResolution::RESOLVED || $punch->employment_id === null) {
            throw new InvalidAdjustment('Only a resolved punch can be voided.');
        }

        $employment = Employment::query()->findOrFail($punch->employment_id);
        $this->authorize($by, $employment);
        $this->assertReason($reason);

        $at = CarbonImmutable::parse($punch->punched_at, config('app.timezone'));
        $workDate = WorkDate::of($at);
        $this->assertAttendanceActive($employment, $workDate);
        $this->assertWorkDateAllowed($employment, $workDate, $at);

        $this->assertPunchNotAlreadyReplaced((int) $punch->id);

        return $this->createAdjustment(
            $employment,
            $workDate,
            AdjustmentType::VOID_PUNCH,
            null,
            (int) $punch->id,
            $reason,
            $by,
            $requireApproval,
        );
    }

    public function changePunch(
        Punch $punch,
        \DateTimeInterface|string $newPunchedAt,
        string $reason,
        User $by,
        bool $requireApproval = false,
    ): AttendanceAdjustment {
        if ($punch->resolution !== PunchResolution::RESOLVED || $punch->employment_id === null) {
            throw new InvalidAdjustment('Only a resolved punch can be changed.');
        }

        $employment = Employment::query()->findOrFail($punch->employment_id);
        $this->authorize($by, $employment);
        $this->assertReason($reason);

        $oldAt = CarbonImmutable::parse($punch->punched_at, config('app.timezone'));
        $newAt = CarbonImmutable::parse($newPunchedAt, config('app.timezone'));
        $workDate = WorkDate::of($oldAt);

        if ($oldAt->format('Y-m-d H:i:s') === $newAt->format('Y-m-d H:i:s')) {
            throw new InvalidAdjustment('The new punch time is the same as the current time.');
        }

        $this->assertAttendanceActive($employment, $workDate);
        $this->assertWorkDateAllowed($employment, $workDate, $newAt);
        $this->assertPunchNotAlreadyReplaced((int) $punch->id);
        $this->assertNoDuplicateAdd((int) $employment->id, $newAt);

        return $this->createAdjustment(
            $employment,
            $workDate,
            AdjustmentType::CHANGE_PUNCH,
            $newAt->format('Y-m-d H:i:s'),
            (int) $punch->id,
            $reason,
            $by,
            $requireApproval,
            $oldAt->format('Y-m-d H:i:s'),
        );
    }

    public function changeApprovedAdd(
        AttendanceAdjustment $oldAdd,
        \DateTimeInterface|string $newPunchedAt,
        string $reason,
        User $by,
        bool $requireApproval = false,
    ): AttendanceAdjustment {
        if (
            $oldAdd->status !== AdjustmentStatus::APPROVED
            || ! in_array($oldAdd->type, [AdjustmentType::ADD_PUNCH, AdjustmentType::CHANGE_PUNCH], true)
        ) {
            throw new InvalidAdjustment('Only an approved add or change punch can be changed.');
        }

        $employment = Employment::query()->findOrFail($oldAdd->employment_id);
        $this->authorize($by, $employment);
        $this->assertReason($reason);

        $oldAt = CarbonImmutable::parse($oldAdd->punched_at, config('app.timezone'));
        $newAt = CarbonImmutable::parse($newPunchedAt, config('app.timezone'));
        $workDate = Carbon::parse($oldAdd->work_date)->toDateString();

        if ($oldAt->format('Y-m-d H:i:s') === $newAt->format('Y-m-d H:i:s')) {
            throw new InvalidAdjustment('The new punch time is the same as the current time.');
        }

        $this->assertAttendanceActive($employment, $workDate);
        $this->assertWorkDateAllowed($employment, $workDate, $newAt);

        // Changing back to the original device punch time: cancel the change (restore punch).
        if ($oldAdd->type === AdjustmentType::CHANGE_PUNCH && $oldAdd->punch_id !== null) {
            $original = Punch::query()->find((int) $oldAdd->punch_id);
            if ($original !== null) {
                $originalAt = CarbonImmutable::parse($original->punched_at, config('app.timezone'));
                if ($originalAt->format('Y-m-d H:i:s') === $newAt->format('Y-m-d H:i:s')) {
                    return $this->createAdjustment(
                        $employment,
                        $workDate,
                        AdjustmentType::CHANGE_PUNCH,
                        null,
                        null,
                        $reason,
                        $by,
                        $requireApproval,
                        $oldAt->format('Y-m-d H:i:s'),
                        (int) $oldAdd->id,
                        $newAt->format('Y-m-d H:i:s'),
                    );
                }
            }
        }

        $this->assertNoDuplicateAdd((int) $employment->id, $newAt);

        return $this->createAdjustment(
            $employment,
            $workDate,
            AdjustmentType::CHANGE_PUNCH,
            $newAt->format('Y-m-d H:i:s'),
            null,
            $reason,
            $by,
            $requireApproval,
            $oldAt->format('Y-m-d H:i:s'),
            (int) $oldAdd->id,
        );
    }

    /** Cancel a pending void/change on this punch so the same punch can be re-edited. */
    public function cancelPendingReplacement(Punch $punch, User $by): void
    {
        $pending = AttendanceAdjustment::withoutGlobalScopes()
            ->where('punch_id', $punch->id)
            ->whereIn('type', [AdjustmentType::VOID_PUNCH, AdjustmentType::CHANGE_PUNCH])
            ->where('status', AdjustmentStatus::PENDING)
            ->orderBy('id')
            ->get();

        foreach ($pending as $adjustment) {
            $this->cancel($adjustment, $by);
        }
    }

    /** Cancel a pending add/change at the given minute so the slot can be re-edited. */
    public function cancelPendingAt(Employment $employment, string $date, string $time, User $by): void
    {
        $at = CarbonImmutable::parse($date.' '.$time, config('app.timezone'));
        $minuteStart = $at->format('Y-m-d H:i:00');
        $minuteEnd = $at->format('Y-m-d H:i:59');

        $pending = AttendanceAdjustment::withoutGlobalScopes()
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', $date)
            ->whereIn('type', [AdjustmentType::ADD_PUNCH, AdjustmentType::CHANGE_PUNCH])
            ->where('status', AdjustmentStatus::PENDING)
            ->where('punched_at', '>=', $minuteStart)
            ->where('punched_at', '<=', $minuteEnd)
            ->orderBy('id')
            ->get();

        foreach ($pending as $adjustment) {
            $this->cancel($adjustment, $by);
        }
    }

    public function cancel(AttendanceAdjustment $a, User $by): AttendanceAdjustment
    {
        $employment = Employment::query()->findOrFail($a->employment_id);

        if ($a->status === AdjustmentStatus::PENDING) {
            if ((int) $a->requested_by !== (int) $by->id) {
                throw new AuthorizationException('This action is unauthorized.');
            }

            return DB::transaction(function () use ($a, $by) {
                if ($a->approval_request_id !== null) {
                    $request = $a->approvalRequest;
                    if ($request !== null && $request->status === ApprovalStatus::PENDING) {
                        $this->approvals->cancel($request, $by);
                    }
                }

                $a->update(['status' => AdjustmentStatus::CANCELLED]);

                return $a->fresh();
            });
        }

        if ($a->status === AdjustmentStatus::APPROVED) {
            $this->authorizeDirect($by, $employment);

            if ($a->type === AdjustmentType::MOVE_PUNCH) {
                return DB::transaction(function () use ($a, $by): AttendanceAdjustment {
                    $this->assertMovePeriodsOpen($a);
                    $a->update([
                        'status' => AdjustmentStatus::CANCELLED,
                        'decided_by' => $by->id,
                        'decided_at' => now(),
                    ]);
                    $this->recomputeMove($a);

                    return $a->fresh();
                });
            }

            if ($a->type === AdjustmentType::UNDO_MOVE) {
                throw new InvalidAdjustment('This adjustment cannot be cancelled.');
            }

            $workDate = Carbon::parse($a->work_date)->toDateString();
            if (app(PayPeriodService::class)->isDateLocked((int) $a->company_id, $workDate)) {
                throw new InvalidAdjustment('That period is closed.');
            }

            $a->update([
                'status' => AdjustmentStatus::CANCELLED,
                'decided_by' => $by->id,
                'decided_at' => now(),
            ]);

            app(TimecardService::class)->compute((int) $a->employment_id, $workDate);

            return $a->fresh();
        }

        throw new InvalidAdjustment('This adjustment cannot be cancelled.');
    }

    /** Adjustments for the employment and work date with status APPROVED. */
    public function approvedFor(int $employmentId, string $workDate): Collection
    {
        return AttendanceAdjustment::withoutGlobalScopes()
            ->where('employment_id', $employmentId)
            ->whereDate('work_date', $workDate)
            ->where('status', AdjustmentStatus::APPROVED)
            ->orderBy('id')
            ->get();
    }

    /** Count of PENDING adjustments with work_date inside the period. */
    public function pendingCount(PayPeriod $period): int
    {
        $start = Carbon::parse($period->start_date)->toDateString();
        $end = Carbon::parse($period->end_date)->toDateString();

        return AttendanceAdjustment::withoutGlobalScopes()
            ->where('company_id', $period->company_id)
            ->where('status', AdjustmentStatus::PENDING)
            ->where(function ($query) use ($start, $end): void {
                $query->where(function ($q) use ($start, $end): void {
                    $q->whereDate('work_date', '>=', $start)
                        ->whereDate('work_date', '<=', $end);
                })->orWhere(function ($q) use ($start, $end): void {
                    $q->whereIn('type', [AdjustmentType::MOVE_PUNCH, AdjustmentType::UNDO_MOVE])
                        ->whereDate('punched_at', '>=', $start)
                        ->whereDate('punched_at', '<=', $end);
                });
            })
            ->count();
    }

    public function markApproved(AttendanceAdjustment $a, User $by): AttendanceAdjustment
    {
        if (in_array($a->type, [AdjustmentType::MOVE_PUNCH, AdjustmentType::UNDO_MOVE], true)) {
            return DB::transaction(function () use ($a, $by): AttendanceAdjustment {
                $a = AttendanceAdjustment::withoutGlobalScopes()->whereKey($a->id)->lockForUpdate()->firstOrFail();
                if ($a->status !== AdjustmentStatus::PENDING) {
                    throw new InvalidAdjustment('This adjustment is no longer waiting for approval.');
                }

                if ($a->type === AdjustmentType::MOVE_PUNCH) {
                    $punch = Punch::query()->whereKey($a->punch_id)->lockForUpdate()->first();
                    if ($punch === null || (int) $punch->employment_id !== (int) $a->employment_id) {
                        throw new InvalidAdjustment('The original punch is no longer available for this employee.');
                    }
                    $this->validateMove($punch, Carbon::parse($a->work_date)->toDateString(), (int) $a->id);
                } else {
                    $this->assertMovePeriodsOpen($a);
                    $move = AttendanceAdjustment::withoutGlobalScopes()
                        ->where('punch_id', $a->punch_id)
                        ->where('employment_id', $a->employment_id)
                        ->where('type', AdjustmentType::MOVE_PUNCH)
                        ->where('status', AdjustmentStatus::APPROVED)
                        ->lockForUpdate()
                        ->first();
                    if ($move === null) {
                        throw new InvalidAdjustment('This punch is no longer moved.');
                    }
                    $move->update([
                        'status' => AdjustmentStatus::CANCELLED,
                        'decided_by' => $by->id,
                        'decided_at' => now(),
                    ]);
                }

                $a->update([
                    'status' => AdjustmentStatus::APPROVED,
                    'decided_by' => $by->id,
                    'decided_at' => now(),
                ]);
                $this->recomputeMove($a);

                return $a->fresh();
            });
        }

        $a->update([
            'status' => AdjustmentStatus::APPROVED,
            'decided_by' => $by->id,
            'decided_at' => now(),
        ]);

        app(TimecardService::class)->compute(
            (int) $a->employment_id,
            Carbon::parse($a->work_date)->toDateString(),
        );

        return $a->fresh();
    }

    public function markRejected(AttendanceAdjustment $a): AttendanceAdjustment
    {
        $a->update(['status' => AdjustmentStatus::REJECTED]);

        return $a->fresh();
    }

    private function createAdjustment(
        Employment $e,
        string $workDate,
        AdjustmentType $type,
        ?string $punchedAt,
        ?int $punchId,
        string $reason,
        User $by,
        bool $requireApproval = false,
        ?string $oldTime = null,
        ?int $cancelAdjustmentId = null,
        ?string $displayTime = null,
    ): AttendanceAdjustment {
        $direct = ! $requireApproval && $by->can('attendance.adjust.direct');

        return DB::transaction(function () use ($e, $workDate, $type, $punchedAt, $punchId, $reason, $by, $direct, $oldTime, $cancelAdjustmentId, $displayTime) {
            $adjustment = AuditLogger::withReason($reason, function () use ($e, $workDate, $type, $punchedAt, $punchId, $reason, $by, $direct) {
                return AttendanceAdjustment::query()->create([
                    'company_id' => $e->company_id,
                    'employment_id' => $e->id,
                    'work_date' => $workDate,
                    'type' => $type,
                    'punched_at' => $punchedAt,
                    'punch_id' => $punchId,
                    'reason' => $reason,
                    'status' => $direct ? AdjustmentStatus::APPROVED : AdjustmentStatus::PENDING,
                    'approval_request_id' => null,
                    'requested_by' => $by->id,
                    'decided_by' => $direct ? $by->id : null,
                    'decided_at' => $direct ? now() : null,
                ]);
            });

            if ($direct) {
                if ($cancelAdjustmentId !== null) {
                    $this->cancelApprovedAddQuietly($cancelAdjustmentId, $by);
                }
                if ($type === AdjustmentType::MOVE_PUNCH) {
                    $this->recomputeMove($adjustment);
                } else {
                    app(TimecardService::class)->compute((int) $e->id, $workDate);
                }

                return $adjustment->fresh();
            }

            $time = $displayTime ?? $punchedAt;
            if ($time === null && $punchId !== null) {
                $voided = Punch::query()->find($punchId);
                $time = $voided !== null ? Carbon::parse($voided->punched_at)->format('Y-m-d H:i:s') : null;
            }

            $resolvedOld = $oldTime;
            if ($resolvedOld === null && $type === AdjustmentType::VOID_PUNCH) {
                $resolvedOld = $time;
            }
            if ($resolvedOld === null && $type === AdjustmentType::CHANGE_PUNCH && $punchId !== null) {
                $voided = Punch::query()->find($punchId);
                $resolvedOld = $voided !== null ? Carbon::parse($voided->punched_at)->format('Y-m-d H:i:s') : null;
            }

            $payload = [
                'type' => $type->value,
                'work_date' => $workDate,
                'time' => $type === AdjustmentType::VOID_PUNCH ? null : $time,
                'old_time' => $type === AdjustmentType::ADD_PUNCH ? null : $resolvedOld,
                'reason' => $reason,
            ];
            if ($type === AdjustmentType::MOVE_PUNCH || $type === AdjustmentType::UNDO_MOVE) {
                $original = WorkDate::of(CarbonImmutable::parse($punchedAt, config('app.timezone')));
                $payload['old_work_date'] = $type === AdjustmentType::MOVE_PUNCH ? $original : $workDate;
                $payload['new_work_date'] = $type === AdjustmentType::MOVE_PUNCH ? $workDate : $original;
                if ($type === AdjustmentType::UNDO_MOVE) {
                    $payload['undo_adjustment_id'] = $cancelAdjustmentId;
                }
            } elseif ($cancelAdjustmentId !== null) {
                $payload['cancel_adjustment_id'] = $cancelAdjustmentId;
            }

            $request = $this->approvals->submit(
                'ATTENDANCE_ADJUSTMENT',
                (int) $e->company_id,
                AttendanceAdjustment::class,
                $adjustment->id,
                ApprovalActionType::CREATE,
                $payload,
                $by,
                (int) $e->id,
            );

            $adjustment->update(['approval_request_id' => $request->id]);

            return $adjustment->fresh(['approvalRequest']);
        });
    }

    private function cancelApprovedAddQuietly(int $adjustmentId, User $by): void
    {
        $old = AttendanceAdjustment::withoutGlobalScopes()->find($adjustmentId);
        if (
            $old === null
            || $old->status !== AdjustmentStatus::APPROVED
            || ! in_array($old->type, [AdjustmentType::ADD_PUNCH, AdjustmentType::CHANGE_PUNCH], true)
        ) {
            return;
        }

        $old->update([
            'status' => AdjustmentStatus::CANCELLED,
            'decided_by' => $by->id,
            'decided_at' => now(),
        ]);
    }

    private function assertPunchNotAlreadyReplaced(int $punchId): void
    {
        $moved = AttendanceAdjustment::withoutGlobalScopes()
            ->where('punch_id', $punchId)
            ->where('type', AdjustmentType::MOVE_PUNCH)
            ->whereIn('status', [AdjustmentStatus::PENDING, AdjustmentStatus::APPROVED])
            ->exists();
        if ($moved) {
            throw new InvalidAdjustment('This punch has a move to another work day. Undo or cancel the move first.');
        }

        $exists = AttendanceAdjustment::withoutGlobalScopes()
            ->where('punch_id', $punchId)
            ->whereIn('type', [AdjustmentType::VOID_PUNCH, AdjustmentType::CHANGE_PUNCH])
            ->whereIn('status', [AdjustmentStatus::PENDING, AdjustmentStatus::APPROVED])
            ->exists();

        if ($exists) {
            throw new InvalidAdjustment('This punch already has a void or change adjustment.');
        }
    }

    private function authorize(User $by, Employment $e): void
    {
        if (! $by->can('attendance.adjust')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        if (! $this->canAccessCompany($by, (int) $e->company_id)) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }

    private function authorizeDirect(User $by, Employment $e): void
    {
        $this->authorize($by, $e);

        if (! $by->can('attendance.adjust.direct')) {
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

    private function assertReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidAdjustment('A reason of at least 5 characters is required.');
        }
    }

    private function assertAttendanceActive(Employment $e, string $workDate): void
    {
        if (! $e->isAttendanceActiveOn($workDate)) {
            throw new AttendanceNotActive('Attendance is not active for this employee on this date.');
        }
    }

    private function assertWorkDateAllowed(Employment $e, string $workDate, CarbonImmutable $punchedAt): void
    {
        if (app(PayPeriodService::class)->isDateLocked((int) $e->company_id, $workDate)) {
            throw new InvalidAdjustment('That period is closed.');
        }

        $hire = Carbon::parse($e->hire_date)->toDateString();
        $exit = $e->exit_date !== null ? Carbon::parse($e->exit_date)->toDateString() : null;
        $now = CarbonImmutable::now(config('app.timezone'));

        if ($workDate < $hire) {
            throw new InvalidAdjustment('The work date is before the hire date.');
        }

        if ($exit !== null && $workDate > $exit) {
            throw new InvalidAdjustment('The work date is after the exit date.');
        }

        if ($punchedAt->gt($now)) {
            throw new InvalidAdjustment('A punch time cannot be in the future.');
        }
    }

    private function assertNoDuplicateAdd(int $employmentId, CarbonImmutable $at): void
    {
        $minuteStart = $at->format('Y-m-d H:i:00');
        $minuteEnd = $at->format('Y-m-d H:i:59');

        $supersededPunchIds = AttendanceAdjustment::withoutGlobalScopes()
            ->where('employment_id', $employmentId)
            ->whereIn('type', [AdjustmentType::VOID_PUNCH, AdjustmentType::CHANGE_PUNCH])
            ->whereIn('status', [AdjustmentStatus::PENDING, AdjustmentStatus::APPROVED])
            ->whereNotNull('punch_id')
            ->pluck('punch_id')
            ->all();

        $rawExists = Punch::query()
            ->where('employment_id', $employmentId)
            ->where('resolution', PunchResolution::RESOLVED)
            ->where('punched_at', '>=', $minuteStart)
            ->where('punched_at', '<=', $minuteEnd)
            ->when($supersededPunchIds !== [], fn ($query) => $query->whereNotIn('id', $supersededPunchIds))
            ->exists();

        if ($rawExists) {
            throw new InvalidAdjustment('A punch already exists at that minute.');
        }

        $adjExists = AttendanceAdjustment::withoutGlobalScopes()
            ->where('employment_id', $employmentId)
            ->whereIn('type', [AdjustmentType::ADD_PUNCH, AdjustmentType::CHANGE_PUNCH])
            ->whereIn('status', [AdjustmentStatus::PENDING, AdjustmentStatus::APPROVED])
            ->where('punched_at', '>=', $minuteStart)
            ->where('punched_at', '<=', $minuteEnd)
            ->exists();

        if ($adjExists) {
            throw new InvalidAdjustment('An adjustment already exists at that minute.');
        }
    }
}
