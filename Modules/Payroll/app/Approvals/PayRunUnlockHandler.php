<?php

namespace Modules\Payroll\Approvals;

use App\Models\User;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Services\PayRunService;
use Modules\Workflow\Contracts\AppliesApproval;
use Modules\Workflow\Models\ApprovalRequest;

final class PayRunUnlockHandler implements AppliesApproval
{
    public function __construct(private readonly PayRunService $payRuns) {}

    public function apply(ApprovalRequest $request): void
    {
        $run = PayRun::query()->findOrFail($request->subject_id);
        $by = User::query()->findOrFail($request->requested_by);
        $reason = trim((string) ($request->payload['reason'] ?? ''));

        $this->payRuns->approveUnlock($run, $by, $reason);
    }
}
