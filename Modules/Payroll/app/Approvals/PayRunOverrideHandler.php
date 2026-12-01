<?php

namespace Modules\Payroll\Approvals;

use App\Models\User;
use Modules\Payroll\Models\PayRunOverride;
use Modules\Payroll\Services\PayRunOverrideService;
use Modules\Workflow\Contracts\AppliesApproval;
use Modules\Workflow\Models\ApprovalRequest;

final class PayRunOverrideHandler implements AppliesApproval
{
    public function __construct(private readonly PayRunOverrideService $overrides) {}

    public function apply(ApprovalRequest $request): void
    {
        $override = PayRunOverride::query()->findOrFail($request->subject_id);
        $by = User::query()->findOrFail($request->requested_by);
        $this->overrides->markApproved($override, (int) $request->id, $by);
    }
}
