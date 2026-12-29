<?php

namespace Modules\Attendance\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Exceptions\AttendanceNotActive;
use Modules\Attendance\Exceptions\InvalidPunch;
use Modules\Attendance\Jobs\RecomputeTimecards;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\Device;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Timecards\WorkDate;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Services\LeaveService;

final class ManualPunchService
{
    public function __construct(
        private readonly PunchIngestService $ingest,
        private readonly EnrolmentService $enrolments,
    ) {}

    public function create(Device $device, int $deviceUserId, string $punchedAt, ?int $verifyMode, ?int $state): void
    {
        $this->assertResolvedEmploymentActive($device, $deviceUserId, $punchedAt);

        $result = $this->ingest->ingest($device, [[
            'device_user_id' => $deviceUserId,
            'punched_at' => $punchedAt,
            'verify_mode' => $verifyMode,
            'state' => $state,
        ]]);

        if ($result->inserted === 1) {
            return;
        }

        if ($result->duplicates > 0) {
            throw new InvalidPunch('A punch already exists for this device, fingerprint id, and time.');
        }

        throw new InvalidPunch('That time cannot be stored. Use a time after 2020 that is not more than a day ahead.');
    }

    public function update(Punch $punch, Device $device, int $deviceUserId, string $punchedAt, ?int $verifyMode, ?int $state): void
    {
        $this->assertNotMoved($punch);

        $oldEmploymentId = $punch->employment_id !== null ? (int) $punch->employment_id : null;
        $oldWorkDate = $oldEmploymentId !== null ? WorkDate::of($punch->punched_at) : null;

        $duplicate = Punch::query()
            ->where('device_id', $device->id)
            ->where('device_user_id', $deviceUserId)
            ->where('punched_at', $punchedAt)
            ->whereKeyNot($punch->id)
            ->exists();

        if ($duplicate) {
            throw new InvalidPunch('A punch already exists for this device, fingerprint id, and time.');
        }

        $employmentId = $this->enrolments->resolve($device->device_group, $deviceUserId, $punchedAt);
        $this->assertEmploymentActiveOn($employmentId, $punchedAt);

        $punch->allowManualChange = true;
        $punch->device_id = $device->id;
        $punch->device_user_id = $deviceUserId;
        $punch->punched_at = $punchedAt;
        $punch->verify_mode = $verifyMode;
        $punch->raw_state = $state;
        $punch->employment_id = $employmentId;
        $punch->resolution = $employmentId !== null
            ? PunchResolution::RESOLVED
            : PunchResolution::UNRESOLVED;

        try {
            $punch->save();
        } catch (QueryException) {
            throw new InvalidPunch('A punch already exists for this device, fingerprint id, and time.');
        }

        $at = CarbonImmutable::parse($punchedAt, config('app.timezone'));
        $workDate = WorkDate::of($at);
        if ($employmentId !== null) {
            app(LeaveService::class)->voidIfAttended((int) $employmentId, $workDate);
        }
        $this->recompute($oldEmploymentId, $oldWorkDate, $employmentId, $workDate);
    }

    public function delete(Punch $punch): void
    {
        $this->assertNotMoved($punch, deleting: true);

        $employmentId = $punch->employment_id !== null ? (int) $punch->employment_id : null;
        $workDate = $employmentId !== null ? WorkDate::of($punch->punched_at) : null;

        $punch->allowManualChange = true;
        $punch->delete();

        if ($employmentId !== null && $workDate !== null) {
            RecomputeTimecards::dispatch([[$employmentId, $workDate]]);
        }
    }

    private function assertNotMoved(Punch $punch, bool $deleting = false): void
    {
        $moves = AttendanceAdjustment::withoutGlobalScopes()
            ->where('punch_id', $punch->id)
            ->whereIn('type', [AdjustmentType::MOVE_PUNCH, AdjustmentType::UNDO_MOVE])
            ->get();

        foreach ($moves as $move) {
            if ($move->type === AdjustmentType::MOVE_PUNCH
                && in_array($move->status, [AdjustmentStatus::PENDING, AdjustmentStatus::APPROVED], true)) {
                throw new InvalidPunch('This punch has a move to another work day. Undo or cancel the move first.');
            }
        }

        if ($deleting && $moves->isNotEmpty()) {
            throw new InvalidPunch('This punch has a work day change history and cannot be deleted.');
        }
    }

    private function recompute(?int $oldEmploymentId, ?string $oldWorkDate, ?int $newEmploymentId, string $newWorkDate): void
    {
        $pairs = [];

        if ($oldEmploymentId !== null && $oldWorkDate !== null) {
            $pairs[$oldEmploymentId.'|'.$oldWorkDate] = [$oldEmploymentId, $oldWorkDate];
        }

        if ($newEmploymentId !== null) {
            $pairs[$newEmploymentId.'|'.$newWorkDate] = [$newEmploymentId, $newWorkDate];
        }

        if ($pairs !== []) {
            RecomputeTimecards::dispatch(array_values($pairs));
        }
    }

    private function assertResolvedEmploymentActive(Device $device, int $deviceUserId, string $punchedAt): void
    {
        $employmentId = $this->enrolments->resolve($device->device_group, $deviceUserId, $punchedAt);
        $this->assertEmploymentActiveOn($employmentId, $punchedAt);
    }

    private function assertEmploymentActiveOn(?int $employmentId, string $punchedAt): void
    {
        if ($employmentId === null) {
            return;
        }

        $employment = Employment::query()->find($employmentId);
        if ($employment === null) {
            return;
        }

        $day = WorkDate::of(CarbonImmutable::parse($punchedAt, config('app.timezone')));
        if (! $employment->isAttendanceActiveOn($day)) {
            throw new AttendanceNotActive('Attendance is not active for this employee on this date.');
        }
    }
}
