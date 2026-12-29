<?php

namespace Modules\Attendance\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Timecards\WorkDate;

final class DayAfterPunchService
{
    public function __construct(private readonly TimecardService $timecards) {}

    /** @return list<array<string, mixed>> */
    public function find(string $date, string $until, User $user): array
    {
        $start = CarbonImmutable::parse($date.' 00:00:00', config('app.timezone'));
        $end = CarbonImmutable::parse($date.' '.substr($until, 0, 5).':59', config('app.timezone'));
        $previous = $start->subDay()->toDateString();

        $punches = Punch::query()
            ->with('employment.person')
            ->where('resolution', PunchResolution::RESOLVED)
            ->where('punched_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('punched_at', '<=', $end->format('Y-m-d H:i:s'))
            ->whereHas('employment')
            ->orderBy('punched_at')
            ->get();

        $companies = $user->all_companies
            ? null
            : $user->companies()->pluck('companies.id')->map(fn ($id) => (int) $id)->all();

        $adjustments = AttendanceAdjustment::query()
            ->whereIn('punch_id', $punches->pluck('id')->all())
            ->whereIn('status', [AdjustmentStatus::PENDING, AdjustmentStatus::APPROVED])
            ->orderBy('id')
            ->get()
            ->groupBy('punch_id');

        $previousPunches = [];
        $rows = [];

        foreach ($punches as $punch) {
            $employment = $punch->employment;
            if ($employment === null) {
                continue;
            }
            if ($companies !== null && ! in_array((int) $employment->company_id, $companies, true)) {
                continue;
            }

            $employmentId = (int) $employment->id;
            if (! array_key_exists($employmentId, $previousPunches)) {
                $previousPunches[$employmentId] = $this->timecards->effectivePunches($employmentId, $previous);
            }
            $before = $previousPunches[$employmentId];
            $at = CarbonImmutable::parse($punch->punched_at, config('app.timezone'));

            $row = [
                'punch_id' => (int) $punch->id,
                'employee_no' => (string) $employment->employee_no,
                'name' => (string) ($employment->person?->displayCallingName() ?? ''),
                'previous_in' => isset($before[0]) ? $before[0]->format('Y-m-d H:i:s') : '',
                'punched_at' => $at->format('Y-m-d H:i:s'),
                'target_date' => $previous,
                'status' => '',
                'selectable' => true,
                'adjustment_id' => null,
                'can_undo' => false,
                'undo_label' => 'Undo move',
            ];

            $related = $adjustments->get($punch->id, collect());
            $move = $related->first(fn (AttendanceAdjustment $a) => $a->type === AdjustmentType::MOVE_PUNCH);
            $undo = $related->first(fn (AttendanceAdjustment $a) => $a->type === AdjustmentType::UNDO_MOVE
                && $a->status === AdjustmentStatus::PENDING);
            $other = $related->first(fn (AttendanceAdjustment $a) => in_array(
                $a->type,
                [AdjustmentType::VOID_PUNCH, AdjustmentType::CHANGE_PUNCH],
                true,
            ));

            if ($move !== null) {
                $row['selectable'] = false;
                $row['target_date'] = $move->work_date->toDateString();
                $row['adjustment_id'] = (int) $move->id;
                if ($move->status === AdjustmentStatus::PENDING) {
                    $row['status'] = 'Waiting for approval';
                    $row['can_undo'] = (int) $move->requested_by === (int) $user->id;
                    $row['undo_label'] = 'Cancel request';
                } else {
                    $row['status'] = 'Moved to '.$move->work_date->toDateString();
                    if ($undo !== null) {
                        $row['status'] .= ' · Undo waiting for approval';
                    } else {
                        $row['can_undo'] = true;
                    }
                }
            } elseif ($other !== null) {
                $row['selectable'] = false;
                $row['status'] = 'Has a void or change adjustment';
            } elseif (WorkDate::of($at) === $previous) {
                $row['selectable'] = false;
                $row['status'] = 'Already on previous work day';
            } elseif ($before === []) {
                $row['selectable'] = false;
                $row['status'] = 'No punch on previous work day';
            }

            if (! $user->can('attendance.adjust')) {
                $row['selectable'] = false;
                $row['can_undo'] = false;
            }

            $rows[] = $row;
        }

        usort($rows, fn (array $a, array $b) => [$a['employee_no'], $a['punched_at']] <=> [$b['employee_no'], $b['punched_at']]);

        return $rows;
    }
}
