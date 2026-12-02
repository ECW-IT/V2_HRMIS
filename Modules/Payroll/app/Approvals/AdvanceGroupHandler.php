<?php

namespace Modules\Payroll\Approvals;

use App\Models\User;
use Modules\Payroll\Models\SalaryAdvanceGroup;
use Modules\Payroll\Services\AdvanceGroupService;
use Modules\Workflow\Contracts\AppliesApproval;
use Modules\Workflow\Models\ApprovalRequest;

final class AdvanceGroupHandler implements AppliesApproval
{
    public function __construct(private readonly AdvanceGroupService $groups) {}

    public function apply(ApprovalRequest $request): void
    {
        $group = SalaryAdvanceGroup::query()->findOrFail($request->subject_id);
        $by = User::query()->findOrFail($request->requested_by);
        $this->groups->approve($group, $by, $request->id);
    }
}
