<?php

namespace Modules\Attendance\Approvals;

use App\Models\User;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Services\AdjustmentService;
use Modules\Workflow\Contracts\AppliesApproval;
use Modules\Workflow\Enums\Decision;
use Modules\Workflow\Models\ApprovalRequest;

final class AttendanceAdjustmentHandler implements AppliesApproval
{
    public function __construct(private readonly AdjustmentService $adjustments) {}

    public function apply(ApprovalRequest $request): void
    {
        $adjustment = AttendanceAdjustment::withoutGlobalScopes()->findOrFail($request->subject_id);

        $action = $request->actions()
            ->where('decision', Decision::APPROVED)
            ->orderByDesc('id')
            ->first();

        $by = $action !== null
            ? User::query()->findOrFail($action->user_id)
            : User::query()->findOrFail($request->requested_by);

        $cancelId = $request->payload['cancel_adjustment_id'] ?? null;
        if (is_numeric($cancelId)) {
            $old = AttendanceAdjustment::withoutGlobalScopes()->find((int) $cancelId);
            if ($old !== null && $old->status === AdjustmentStatus::APPROVED) {
                $old->update([
                    'status' => AdjustmentStatus::CANCELLED,
                    'decided_by' => $by->id,
                    'decided_at' => now(),
                ]);
            }
        }

        $this->adjustments->markApproved($adjustment, $by);
    }
}
