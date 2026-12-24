<?php

namespace Modules\Attendance\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Enums\DecisionLogKind;
use Modules\Attendance\Exceptions\InvalidOtDecision;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Models\TimecardDecisionLog;
use Modules\Calendar\Models\PayPeriod;
use Modules\Calendar\Services\PayPeriodService;

final class LateApprovalService
{
    /** Computed late of a timecard in minutes: late_in_minutes + early_out_minutes. */
    public function computed(Timecard $t): int
    {
        return (int) $t->late_in_minutes + (int) $t->early_out_minutes;
    }

    public function approve(Timecard $t, User $by): Timecard
    {
        $this->authorize($by, $t);
        $this->assertCanDecide($t, $by);

        $approved = $this->computed($t);

        return $this->writeDecision($t, $approved, $by);
    }

    /**
     * Approve each timecard for all computed late.
     *
     * @param  list<int|string>  $timecardIds
     * @return array{approved: int, skipped: array<int, string>}
     */
    public function approveMany(array $timecardIds, User $by): array
    {
        $approved = 0;
        $skipped = [];

        foreach ($timecardIds as $id) {
            $timecard = Timecard::withoutGlobalScopes()->find($id);
            if ($timecard === null) {
                $skipped[(int) $id] = 'Timecard not found.';

                continue;
            }

            try {
                $this->approve($timecard, $by);
                $approved++;
            } catch (\Throwable $e) {
                $skipped[(int) $id] = $e->getMessage();
            }
        }

        return ['approved' => $approved, 'skipped' => $skipped];
    }

    /** Timecards in the period with computed late > 0, not waived, and late_approved_minutes null. */
    public function undecidedCount(PayPeriod $period): int
    {
        return Timecard::withoutGlobalScopes()
            ->where('pay_period_id', $period->id)
            ->whereNull('late_approved_minutes')
            ->where('late_waived', false)
            ->whereRaw('(late_in_minutes + early_out_minutes) > 0')
            ->count();
    }

    private function writeDecision(Timecard $t, int $approved, User $by): Timecard
    {
        $old = $t->late_approved_minutes;

        return DB::transaction(function () use ($t, $approved, $by, $old) {
            $t->forceFill([
                'late_approved_minutes' => $approved,
                'late_decided_by' => $by->id,
                'late_decided_at' => now(),
            ])->save();

            TimecardDecisionLog::query()->create([
                'timecard_id' => $t->id,
                'employment_id' => $t->employment_id,
                'work_date' => Carbon::parse($t->work_date)->toDateString(),
                'kind' => DecisionLogKind::LATE_APPROVED->value,
                'old_value' => $old,
                'new_value' => $approved,
                'reason' => null,
                'user_id' => $by->id,
                'created_at' => now(),
            ]);

            return $t->fresh();
        });
    }

    private function authorize(User $by, Timecard $t): void
    {
        if (! $by->can('late.waive')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        if (! $this->canAccessCompany($by, (int) $t->company_id)) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }

    private function assertCanDecide(Timecard $t, User $by): void
    {
        $this->assertOpenPeriod($t);
        $this->assertNotOwn($t, $by);

        if ($t->exception !== null) {
            throw new InvalidOtDecision('A day with an exception cannot have late approved.');
        }

        if ($t->late_waived) {
            throw new InvalidOtDecision('Waived late cannot be approved.');
        }

        if ($this->computed($t) <= 0) {
            throw new InvalidOtDecision('There is no computed late to approve.');
        }
    }

    private function assertOpenPeriod(Timecard $t): void
    {
        $workDate = Carbon::parse($t->work_date)->toDateString();
        if (app(PayPeriodService::class)->isDateLocked((int) $t->company_id, $workDate)) {
            throw new InvalidOtDecision('That period is closed.');
        }
    }

    private function assertNotOwn(Timecard $t, User $by): void
    {
        $employment = $t->relationLoaded('employment')
            ? $t->employment
            : $t->employment()->first();

        if ($employment !== null && $by->person_id !== null && (int) $by->person_id === (int) $employment->person_id) {
            throw new InvalidOtDecision('You cannot decide late on your own timecard.');
        }
    }

    private function canAccessCompany(User $by, int $companyId): bool
    {
        if ($by->all_companies) {
            return true;
        }

        return $by->companies()->where('companies.id', $companyId)->exists();
    }
}
