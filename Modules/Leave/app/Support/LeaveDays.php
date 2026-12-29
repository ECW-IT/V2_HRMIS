<?php

namespace Modules\Leave\Support;

use Carbon\Carbon;
use Modules\Attendance\Contracts\LeaveDayProvider;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Models\LeaveRequest;

final class LeaveDays implements LeaveDayProvider
{
    /** @var array<string, array<int, array{leave_type_id: int, days: float}|null>> */
    private array $primed = [];

    /** @param  list<int>  $employmentIds */
    public function primeDay(array $employmentIds, string $date): void
    {
        $day = Carbon::parse($date)->toDateString();
        $ids = array_values(array_unique(array_map('intval', $employmentIds)));
        $this->primed[$day] = [];
        foreach ($ids as $id) {
            $this->primed[$day][$id] = null;
        }

        if ($ids === []) {
            return;
        }

        $rows = LeaveRequest::withoutGlobalScopes()
            ->whereIn('employment_id', $ids)
            ->where('date', $day)
            ->where('status', LeaveStatus::APPROVED)
            ->orderBy('id')
            ->get()
            ->groupBy(fn (LeaveRequest $leave) => (int) $leave->employment_id);

        foreach ($rows as $employmentId => $group) {
            $this->primed[$day][(int) $employmentId] = [
                'leave_type_id' => (int) $group->first()->leave_type_id,
                'days' => (float) $group->sum('days'),
            ];
        }
    }

    public function forDay(int $employmentId, string $date): ?array
    {
        $day = Carbon::parse($date)->toDateString();
        if (isset($this->primed[$day]) && array_key_exists($employmentId, $this->primed[$day])) {
            return $this->primed[$day][$employmentId];
        }

        $rows = LeaveRequest::withoutGlobalScopes()
            ->where('employment_id', $employmentId)
            ->where('date', $day)
            ->where('status', LeaveStatus::APPROVED)
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        return [
            'leave_type_id' => (int) $rows->first()->leave_type_id,
            'days' => (float) $rows->sum('days'),
        ];
    }
}
