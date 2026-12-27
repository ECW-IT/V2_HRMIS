<?php

namespace Modules\Payroll\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Services\SummaryService;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Calculator\ComponentSpec;
use Modules\Payroll\Calculator\PayCalculator;
use Modules\Payroll\Calculator\PayInput;
use Modules\Payroll\Enums\OverrideStatus;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exceptions\InvalidPayRunAction;
use Modules\Payroll\Exceptions\PayCalculationError;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunOverride;
use Modules\Payroll\Run\InputBuilder;
use Modules\Workflow\Enums\ApprovalActionType;
use Modules\Workflow\Enums\ApprovalStatus;
use Modules\Workflow\Models\ApprovalRequest;
use Modules\Workflow\Services\ApprovalService;

final class PayRunOverrideService
{
    public function __construct(
        private readonly PayRunService $runs,
        private readonly InputBuilder $builder,
        private readonly PayComponentService $components,
        private readonly PayRuleService $payRules,
        private readonly ApprovalService $approvals,
    ) {}

    public function set(PayRun $run, Employment $e, string $componentCode, string $amount, string $reason, User $by): PayRunOverride
    {
        $this->authorizeOverride($by, (int) $run->company_id);
        $this->assertOpen($run);
        $this->refuseSelf($by, $e);

        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new InvalidPayRunAction('A reason of at least 10 characters is required.');
        }

        if (! $run->employees()->where('employment_id', $e->id)->exists()) {
            throw new InvalidPayRunAction('The employee is not in this pay run.');
        }

        $component = PayComponent::query()->where('code', strtoupper(trim($componentCode)))->first();
        if ($component === null) {
            throw new InvalidPayRunAction('Unknown pay component.');
        }

        $amount = $this->money($amount);
        if (bccomp($amount, '0.00', 2) < 0) {
            throw new InvalidPayRunAction('Override amount cannot be negative.');
        }

        $this->assertOverrideAllowed($run, $e, (string) $component->code, $amount);

        return DB::transaction(function () use ($run, $e, $component, $amount, $reason, $by) {
            $this->cancelPendingFor($run, $e, (int) $component->id, $by);

            $payRunEmployee = $run->employees()->where('employment_id', $e->id)->first();
            $currentLine = $payRunEmployee?->lines()->where('code', $component->code)->first();
            $oldAmount = $currentLine !== null ? $this->money($currentLine->amount) : null;

            $override = PayRunOverride::query()->create([
                'pay_run_id' => $run->id,
                'employment_id' => $e->id,
                'pay_component_id' => $component->id,
                'amount' => $amount,
                'reason' => $reason,
                'status' => OverrideStatus::PENDING,
                'set_by' => $by->id,
                'approval_request_id' => null,
                'cancelled_at' => null,
            ]);

            $request = $this->approvals->submit(
                'PAY_RUN_OVERRIDE',
                (int) $run->company_id,
                PayRunOverride::class,
                $override->id,
                ApprovalActionType::UPDATE,
                [
                    'pay_run_id' => $run->id,
                    'employment_id' => $e->id,
                    'pay_component_id' => $component->id,
                    'component_code' => $component->code,
                    'component_name' => (string) $component->name,
                    'old_amount' => $oldAmount,
                    'amount' => $amount,
                    'reason' => $reason,
                ],
                $by,
                $e->id,
            );

            $override->update(['approval_request_id' => $request->id]);

            return $override->fresh();
        });
    }

    public function markApproved(PayRunOverride $o, int $approvalRequestId, User $by): void
    {
        if ($o->status !== OverrideStatus::PENDING || $o->cancelled_at !== null) {
            throw new InvalidPayRunAction('Only a pending override can be approved.');
        }

        $run = $o->payRun;
        $this->assertOpen($run);

        DB::transaction(function () use ($o, $approvalRequestId, $by, $run) {
            PayRunOverride::query()
                ->where('pay_run_id', $o->pay_run_id)
                ->where('employment_id', $o->employment_id)
                ->where('pay_component_id', $o->pay_component_id)
                ->whereKeyNot($o->id)
                ->where('status', OverrideStatus::APPROVED)
                ->whereNull('cancelled_at')
                ->update([
                    'cancelled_at' => now(),
                    'status' => OverrideStatus::CANCELLED,
                ]);

            $o->update([
                'status' => OverrideStatus::APPROVED,
                'approval_request_id' => $approvalRequestId,
                'cancelled_at' => null,
            ]);

            $this->runs->recalculateEmployee($run->fresh(), (int) $o->employment_id, $by);
        });
    }

    public function markRejected(PayRunOverride $o): void
    {
        if ($o->status === OverrideStatus::PENDING && $o->cancelled_at === null) {
            $o->update([
                'status' => OverrideStatus::REJECTED,
                'cancelled_at' => now(),
            ]);
        }
    }

    public function cancel(PayRunOverride $o, User $by): void
    {
        $run = $o->payRun;
        $this->authorizeOverride($by, (int) $run->company_id);
        $this->assertOpen($run);

        if ($o->cancelled_at !== null || in_array($o->status, [OverrideStatus::CANCELLED, OverrideStatus::REJECTED], true)) {
            throw new InvalidPayRunAction('The override is already cancelled.');
        }

        DB::transaction(function () use ($o, $run, $by) {
            $wasApproved = $o->status === OverrideStatus::APPROVED;

            if ($o->status === OverrideStatus::PENDING && $o->approval_request_id) {
                $request = ApprovalRequest::query()->find($o->approval_request_id);
                if ($request !== null && $request->status === ApprovalStatus::PENDING) {
                    $this->approvals->cancel($request, $by);
                }
            }

            $o->update([
                'cancelled_at' => now(),
                'status' => OverrideStatus::CANCELLED,
            ]);

            if ($wasApproved) {
                $this->runs->recalculateEmployee($run->fresh(), (int) $o->employment_id, $by);
            }
        });
    }

    public function pendingCount(PayRun $run): int
    {
        return PayRunOverride::query()
            ->where('pay_run_id', $run->id)
            ->where('status', OverrideStatus::PENDING)
            ->whereNull('cancelled_at')
            ->count();
    }

    private function cancelPendingFor(PayRun $run, Employment $e, int $componentId, User $by): void
    {
        $pending = PayRunOverride::query()
            ->where('pay_run_id', $run->id)
            ->where('employment_id', $e->id)
            ->where('pay_component_id', $componentId)
            ->where('status', OverrideStatus::PENDING)
            ->whereNull('cancelled_at')
            ->get();

        foreach ($pending as $row) {
            if ($row->approval_request_id) {
                $request = ApprovalRequest::query()->find($row->approval_request_id);
                if ($request !== null && $request->status === ApprovalStatus::PENDING) {
                    $this->approvals->cancel($request, $by);
                }
            }
            $row->update([
                'cancelled_at' => now(),
                'status' => OverrideStatus::CANCELLED,
            ]);
        }
    }

    private function assertOverrideAllowed(PayRun $run, Employment $e, string $code, string $amount): void
    {
        $period = $run->payPeriod;
        $summary = app(SummaryService::class)->final($period)
            ->firstWhere('employment_id', $e->id);

        if ($summary === null) {
            throw new InvalidPayRunAction('The employee is not in this pay run.');
        }

        try {
            $rules = $this->payRules->rulesFor($run->company, $period->end_date);
            $components = $this->componentSpecs();
            $built = $this->builder->build($summary, $run, $rules, $components);
            $input = $built['input'];
            $overrides = $input->overrides;
            $overrides[$code] = $amount;
            $trial = new PayInput(
                basicSalary: $input->basicSalary,
                expectedDays: $input->expectedDays,
                creditedDays: $input->creditedDays,
                extraDays: $input->extraDays,
                lateMinutesChargeable: $input->lateMinutesChargeable,
                otMinutes: $input->otMinutes,
                epfLiable: $input->epfLiable,
                otRate: $input->otRate,
                extraDayMethod: $input->extraDayMethod,
                tier: $input->tier,
                rules: $input->rules,
                components: $input->components,
                items: $input->items,
                carriedForwardIn: $input->carriedForwardIn,
                advances: $input->advances,
                loanInstalments: $input->loanInstalments,
                overrides: $overrides,
                packageAmount: $input->packageAmount,
                fixedPackageAmount: $input->fixedPackageAmount,
                absentDays: $input->absentDays,
                holidayDaysWorked: $input->holidayDaysWorked,
                hasEpfNumber: $input->hasEpfNumber,
                superOtMinutes: $input->superOtMinutes,
                superOtRate: $input->superOtRate,
            );
            app(PayCalculator::class)->calculate($trial);
        } catch (PayCalculationError $ex) {
            throw new InvalidPayRunAction($ex->getMessage(), 0, $ex);
        }
    }

    /** @return array<string, ComponentSpec> */
    private function componentSpecs(): array
    {
        $out = [];
        foreach ($this->components->catalogue() as $c) {
            $out[$c->code] = new ComponentSpec(
                $c->code,
                $c->kind,
                $c->method,
                (int) $c->sheet,
                (bool) $c->epf_liable,
                (bool) $c->taxable,
                (int) $c->display_order,
                $c->night_base_hours !== null ? (int) $c->night_base_hours : null,
                (bool) $c->in_salary_package,
                (bool) $c->is_fixed_allowance,
            );
        }

        return $out;
    }

    private function assertOpen(PayRun $run): void
    {
        if (! in_array($run->status, [PayRunStatus::DRAFT, PayRunStatus::CALCULATED], true)) {
            throw new InvalidPayRunAction('Overrides are only allowed on a draft or calculated run.');
        }
    }

    private function refuseSelf(User $by, Employment $e): void
    {
        if ($by->person_id !== null && (int) $by->person_id === (int) $e->person_id) {
            throw new AuthorizationException('You cannot override your own pay.');
        }
    }

    private function authorizeOverride(User $by, int $companyId): void
    {
        $allowed = $by->can('payrun.override') || $by->can('payrun.manage');
        if (! $allowed || ! $this->canAccessCompany($by, $companyId)) {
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

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
