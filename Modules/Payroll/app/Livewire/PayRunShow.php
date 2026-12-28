<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Calendar\Models\PayPeriod;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Payroll\Calculator\PayCalculator;
use Modules\Payroll\Enums\OverrideStatus;
use Modules\Payroll\Enums\PayRunEmployeeStatus;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exceptions\PayRunBlocked;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Models\PayRunOverride;
use Modules\Payroll\Services\PayRunOverrideService;
use Modules\Payroll\Services\PayRunService;
use Modules\Payroll\Support\PayLineExplainer;
use Modules\Payroll\Support\PayrollNav;

class PayRunShow extends Component
{
    public ?PayRun $run = null;

    public string $year = '';

    public string $month = '';

    public string $filterEmployeeNo = '';

    public string $filterCallingName = '';

    public ?int $selectedEmployeeId = null;

    public string $sendBackReason = '';

    public string $unlockReason = '';

    public string $overrideEmploymentId = '';

    public string $overrideCode = '';

    public string $overrideAmount = '';

    public string $overrideReason = '';

    public ?string $formError = null;

    public ?string $notice = null;

    public ?string $processingLabel = null;

    public bool $showCategoryPayRulesLink = false;

    public bool $showHowCalculated = false;

    /** @var list<string> */
    public array $selectedPayslipIds = [];

    public function mount(?PayRun $run = null): void
    {
        abort_unless(PayrollNav::canSeePayRuns(), 403);
        CompanyContext::ensureSoleSelected();

        if ($run !== null && $run->exists) {
            $this->showRun($run);

            return;
        }

        $latest = $this->latestRun();
        if ($latest !== null) {
            $this->showRun($latest);

            return;
        }

        $today = CarbonImmutable::now(config('app.timezone'));
        $this->year = (string) $today->year;
        $this->month = (string) $today->month;
    }

    public function updatedYear(): void
    {
        $this->loadSelectedMonth();
    }

    public function updatedMonth(): void
    {
        $this->loadSelectedMonth();
    }

    public function selectAllPayslips(): void
    {
        $this->authorize('payroll.export');
        $run = $this->requireRun();
        $run->loadMissing('employees');

        $this->selectedPayslipIds = $run->employees
            ->filter(fn ($employee) => $employee->status === PayRunEmployeeStatus::OK)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }

    public function clearPayslipSelection(): void
    {
        $this->selectedPayslipIds = [];
    }

    public function calculate(PayRunService $runs): void
    {
        $this->authorize('payrun.manage');
        $this->clearMessages();
        $run = $this->requireRun();
        $this->run = $run->fresh();
        $started = microtime(true);
        $partial = $this->hasEmployeeSearch() && $this->run->employees()->exists();

        try {
            $updated = $this->calculateSelected($runs);
            if ($updated === null) {
                return;
            }
        } catch (PayRunBlocked $e) {
            $this->formError = $this->blockedMessage($e);
            $this->showCategoryPayRulesLink = $this->blockedByExtraDayMethod($e)
                && (auth()->user()?->can('payroll.config') ?? false);

            return;
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        } finally {
            $this->dispatch('pay-run-processing-finished');
        }

        $this->run = $updated;
        $this->selectedEmployeeId = null;
        $elapsed = $this->formatDuration(microtime(true) - $started);
        if (! $partial && $updated->status === PayRunStatus::DRAFT) {
            $this->notice = 'Calculation has been queued.';
            $this->processingLabel = 'Processing time: '.$elapsed.'.';
        } else {
            $this->processingLabel = 'Calculated in '.$elapsed.'.';
        }
    }

    public function recalculate(int $employmentId, PayRunService $runs): void
    {
        $this->authorize('payrun.manage');
        $this->clearMessages();
        $run = $this->requireRun();
        $this->run = $run->fresh();
        $started = microtime(true);

        try {
            $row = $runs->recalculateEmployee($this->run, $employmentId, auth()->user());
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        } finally {
            $this->dispatch('pay-run-processing-finished');
        }

        $this->run = $this->run->fresh();
        $this->selectedEmployeeId = $row->id;
        $this->processingLabel = 'Calculated in '.$this->formatDuration(microtime(true) - $started).'.';
    }

    public function approve(PayRunService $runs): void
    {
        $this->authorize('payrun.approve');
        $this->clearMessages();
        $run = $this->requireRun();
        $this->run = $run->fresh();

        try {
            $this->run = $runs->approve($this->run, auth()->user());
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function sendBack(PayRunService $runs): void
    {
        $user = auth()->user();
        abort_unless($user !== null && ($user->can('payrun.approve') || $user->can('payrun.manage')), 403);
        $this->clearMessages();
        $run = $this->requireRun();
        $this->run = $run->fresh();

        try {
            $this->run = $runs->sendBack($this->run, $user, $this->sendBackReason);
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->sendBackReason = '';
    }

    public function requestUnlock(PayRunService $runs): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && ($user->can('payrun.approve') || $user->can('payrun.manage') || $user->can('payrun.lock')),
            403,
        );
        $this->clearMessages();
        $run = $this->requireRun();

        try {
            $runs->requestUnlock($run->fresh(), $user, $this->unlockReason);
            $this->unlockReason = '';
            $this->notice = 'Unlock request submitted to My Approvals.';
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function lock(PayRunService $runs): void
    {
        $this->authorize('payrun.lock');
        $this->clearMessages();
        $run = $this->requireRun();
        $this->run = $run->fresh();

        try {
            $this->run = $runs->lock($this->run, auth()->user());
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    public function selectEmployee(int $payRunEmployeeId): void
    {
        if ($this->selectedEmployeeId === $payRunEmployeeId) {
            $this->closeSalaryDetails();

            return;
        }

        $this->selectedEmployeeId = $payRunEmployeeId;
        $this->showHowCalculated = false;
        $run = $this->requireRun();
        $employee = $run->employees()->whereKey($payRunEmployeeId)->first();
        if ($employee !== null) {
            $this->overrideEmploymentId = (string) $employee->employment_id;
        }
    }

    public function closeSalaryDetails(): void
    {
        $this->selectedEmployeeId = null;
        $this->showHowCalculated = false;
    }

    public function toggleHowCalculated(): void
    {
        abort_unless(auth()->user()?->hasRole('super-admin') ?? false, 403);
        $this->showHowCalculated = ! $this->showHowCalculated;
    }

    public function fillOverrideFromLine(string $code, string $amount): void
    {
        $this->ensureCanOverride();
        $this->overrideCode = $code;
        $this->overrideAmount = $amount;
        $this->overrideReason = '';
        $this->formError = null;
        $this->notice = null;
        $this->dispatch('focus-override-form');
    }

    public function startOverrideAdd(): void
    {
        $this->ensureCanOverride();
        $this->overrideCode = '';
        $this->overrideAmount = '';
        $this->overrideReason = '';
        $this->formError = null;
        $this->notice = null;
        $this->dispatch('focus-override-form');
    }

    public function setOverride(PayRunOverrideService $overrides): void
    {
        $this->ensureCanOverride();
        $this->clearMessages();
        $run = $this->requireRun();
        $this->run = $run->fresh();

        $this->validate([
            'overrideEmploymentId' => ['required', 'integer'],
            'overrideCode' => ['required', 'string'],
            'overrideAmount' => ['required', 'string'],
            'overrideReason' => ['required', 'string'],
        ]);

        $employment = Employment::query()->findOrFail((int) $this->overrideEmploymentId);

        try {
            $overrides->set(
                $this->run,
                $employment,
                $this->overrideCode,
                $this->overrideAmount,
                $this->overrideReason,
                auth()->user(),
            );
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        } catch (AuthorizationException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->overrideAmount = '';
        $this->overrideReason = '';
        $this->overrideCode = '';
        $this->run = $this->run->fresh();
        $selectedId = $this->run->employees()
            ->where('employment_id', $employment->id)
            ->value('id');
        $this->selectedEmployeeId = $selectedId === null ? null : (int) $selectedId;
        $this->notice = 'Override submitted for approval.';
    }

    public function cancelOverride(int $overrideId, PayRunOverrideService $overrides): void
    {
        $this->ensureCanOverride();
        $this->clearMessages();
        $run = $this->requireRun();
        $this->run = $run->fresh();

        $override = PayRunOverride::query()
            ->where('pay_run_id', $this->run->id)
            ->findOrFail($overrideId);

        try {
            $overrides->cancel($override, auth()->user());
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        } catch (AuthorizationException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->run = $this->run->fresh();
    }

    public function render(): View
    {
        abort_unless(PayrollNav::canSeePayRuns(), 403);

        $run = null;
        $employees = collect();
        $selectedEmployee = null;
        $openForChange = false;

        if ($this->run !== null) {
            $run = PayRun::query()
                ->with([
                    'payPeriod',
                    'employees' => fn ($q) => $q->orderBy('employee_no')->with([
                        'employment.person',
                        'lines' => fn ($q) => $q->orderBy('display_order')->with('payComponent'),
                    ]),
                    'events' => fn ($q) => $q->orderBy('id')->with('user'),
                ])
                ->findOrFail($this->run->id);

            $employees = $this->filteredEmployees($run->employees);
            $openForChange = in_array($run->status, [PayRunStatus::DRAFT, PayRunStatus::CALCULATED], true);
            $selectedEmployee = $this->selectedEmployeeId === null
                ? null
                : $run->employees->firstWhere('id', $this->selectedEmployeeId);
        }

        $user = auth()->user();

        $pendingOverrides = collect();
        if ($run !== null && $selectedEmployee !== null) {
            $pendingOverrides = PayRunOverride::query()
                ->with('payComponent')
                ->where('pay_run_id', $run->id)
                ->where('employment_id', $selectedEmployee->employment_id)
                ->where('status', OverrideStatus::PENDING)
                ->whereNull('cancelled_at')
                ->orderBy('id')
                ->get()
                ->filter(fn (PayRunOverride $override) => $override->payComponent !== null)
                ->keyBy(fn (PayRunOverride $override) => (string) $override->payComponent->code);
        }

        return view('payroll::livewire.pay-run-show', [
            'run' => $run,
            'employees' => $employees,
            'selectedEmployee' => $selectedEmployee,
            'pendingOverrides' => $pendingOverrides,
            'years' => $this->yearOptions(),
            'months' => $this->monthOptions(),
            'components' => PayComponent::query()
                ->where('is_active', true)
                ->whereNotIn('code', PayCalculator::forbiddenOverrideCodes())
                ->orderBy('code')
                ->get(),
            'explainer' => app(PayLineExplainer::class),
            'canManage' => $user?->can('payrun.manage') ?? false,
            'canApprove' => $user?->can('payrun.approve') ?? false,
            'canLock' => $user?->can('payrun.lock') ?? false,
            'canOverride' => ($user?->can('payrun.override') ?? false)
                || ($user?->can('payrun.manage') ?? false),
            'canExport' => $user?->can('payroll.export') ?? false,
            'canConfigure' => $user?->can('payroll.config') ?? false,
            'canSendBack' => ($user?->can('payrun.approve') ?? false) || ($user?->can('payrun.manage') ?? false),
            'canRequestUnlock' => ($user?->can('payrun.approve') ?? false)
                || ($user?->can('payrun.manage') ?? false)
                || ($user?->can('payrun.lock') ?? false),
            'openForChange' => $openForChange,
            'draft' => PayRunStatus::DRAFT,
            'calculated' => PayRunStatus::CALCULATED,
            'approved' => PayRunStatus::APPROVED,
            'locked' => PayRunStatus::LOCKED,
            'employeeOk' => PayRunEmployeeStatus::OK,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Pay run',
            'moduleNav' => PayrollNav::items('pay-runs'),
        ]);
    }

    private function loadSelectedMonth(): void
    {
        $this->clearMessages();
        $this->selectedEmployeeId = null;
        $this->selectedPayslipIds = [];
        $this->showHowCalculated = false;

        $year = (int) $this->year;
        $month = (int) $this->month;
        if ($year < 1 || $month < 1 || $month > 12) {
            $this->run = null;

            return;
        }

        $run = $this->runForMonth($year, $month);
        if ($run !== null) {
            $this->showRun($run);

            return;
        }

        if (! (auth()->user()?->can('payrun.manage') ?? false)) {
            $this->run = null;
            $this->formError = 'No pay run for this month.';

            return;
        }

        $companyId = CompanyContext::id();
        abort_unless($companyId !== null, 403);

        $company = Company::query()->findOrFail($companyId);
        $period = app(PayPeriodService::class)->ensure($company, $year, $month);

        try {
            $this->showRun(app(PayRunService::class)->open($period, auth()->user()));
        } catch (DomainException $e) {
            $this->run = null;
            $this->formError = $e->getMessage();
        }
    }

    private function showRun(PayRun $run): void
    {
        $run->loadMissing('payPeriod');
        $this->run = $run;
        $this->year = (string) $run->payPeriod->year;
        $this->month = (string) $run->payPeriod->month;
    }

    private function latestRun(): ?PayRun
    {
        return PayRun::query()
            ->select('pay_runs.*')
            ->join('pay_periods', 'pay_periods.id', '=', 'pay_runs.pay_period_id')
            ->with('payPeriod')
            ->orderByDesc('pay_periods.year')
            ->orderByDesc('pay_periods.month')
            ->first();
    }

    private function runForMonth(int $year, int $month): ?PayRun
    {
        $period = PayPeriod::query()
            ->where('year', $year)
            ->where('month', $month)
            ->first();

        if ($period === null) {
            return null;
        }

        return PayRun::query()->where('pay_period_id', $period->id)->first();
    }

    /** @return list<int> */
    private function yearOptions(): array
    {
        $years = PayPeriod::query()
            ->select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn ($year) => (int) $year)
            ->all();

        $current = (int) CarbonImmutable::now(config('app.timezone'))->year;
        $selected = (int) $this->year;
        foreach ([$current, $selected] as $year) {
            if ($year > 0 && ! in_array($year, $years, true)) {
                $years[] = $year;
            }
        }

        rsort($years);

        return array_values($years);
    }

    /** @return array<int, string> */
    private function monthOptions(): array
    {
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = CarbonImmutable::create(2000, $month, 1)->format('F');
        }

        return $months;
    }

    /**
     * @param  Collection<int, PayRunEmployee>  $employees
     * @return Collection<int, PayRunEmployee>
     */
    private function filteredEmployees(Collection $employees): Collection
    {
        $employeeNo = trim($this->filterEmployeeNo);
        $callingName = trim($this->filterCallingName);

        return $employees
            ->filter(function (PayRunEmployee $employee) use ($employeeNo, $callingName): bool {
                if ($employeeNo !== '' && ! str_contains(mb_strtolower((string) $employee->employee_no), mb_strtolower($employeeNo))) {
                    return false;
                }

                if ($callingName === '') {
                    return true;
                }

                $name = (string) ($employee->employment?->person?->calling_name ?? '');

                return str_contains(mb_strtolower($name), mb_strtolower($callingName));
            })
            ->values();
    }

    private function calculateSelected(PayRunService $runs): ?PayRun
    {
        if (! $this->hasEmployeeSearch() || ! $this->run->employees()->exists()) {
            return $runs->calculate($this->run, auth()->user());
        }

        $this->run->load(['employees.employment.person']);
        $matches = $this->filteredEmployees($this->run->employees);
        if ($matches->isEmpty()) {
            $this->formError = 'No employees match this search.';

            return null;
        }

        $employmentIds = $matches
            ->pluck('employment_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return $runs->recalculateEmployees($this->run, $employmentIds, auth()->user());
    }

    private function hasEmployeeSearch(): bool
    {
        return trim($this->filterEmployeeNo) !== '' || trim($this->filterCallingName) !== '';
    }

    private function requireRun(): PayRun
    {
        abort_unless($this->run !== null, 404);

        return $this->run;
    }

    private function ensureCanOverride(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && ($user->can('payrun.override') || $user->can('payrun.manage')),
            403,
        );
    }

    private function clearMessages(): void
    {
        $this->formError = null;
        $this->notice = null;
        $this->processingLabel = null;
        $this->showCategoryPayRulesLink = false;
    }

    private function formatDuration(float $seconds): string
    {
        $total = max(0, (int) round($seconds));
        $minutes = intdiv($total, 60);
        $rest = $total % 60;

        if ($minutes > 0) {
            return $minutes.' min '.$rest.' sec';
        }

        return $rest.' sec';
    }

    private function blockedMessage(PayRunBlocked $e): string
    {
        $titles = [];
        foreach ($e->checks as $check) {
            if (! $check->blocking || $check->ok) {
                continue;
            }

            $title = $check->title;
            if ($check->code === 'PR05' && $check->employmentIds !== []) {
                $names = EmployeeCategory::query()
                    ->whereIn('id', $check->employmentIds)
                    ->orderBy('level')
                    ->orderBy('name')
                    ->pluck('name')
                    ->all();
                if ($names !== []) {
                    $title .= ' ('.implode(', ', $names).')';
                }
            }
            $titles[] = $title;
        }

        if ($titles === []) {
            return $e->getMessage();
        }

        return $e->getMessage().' '.implode('. ', $titles).'.';
    }

    private function blockedByExtraDayMethod(PayRunBlocked $e): bool
    {
        foreach ($e->checks as $check) {
            if ($check->blocking && ! $check->ok && $check->code === 'PR05') {
                return true;
            }
        }

        return false;
    }
}
