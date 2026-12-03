<?php

namespace Modules\Payroll\Livewire;

use App\Support\Company\CompanyContext;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Calendar\Models\PayPeriod;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\Company;
use Modules\Payroll\Services\ProvisionalEarningsService;
use Modules\Payroll\Support\PayrollNav;
use RuntimeException;

class CurrentEarningsIndex extends Component
{
    public string $payPeriodId = '';

    public ?int $breakdownEmploymentId = null;

    public string $breakdownEmployeeLabel = '';

    /** @var array{
     *   net: string,
     *   gross: string,
     *   total_deductions: string,
     *   lines: list<array{code: string, name: string, kind: string, amount: string}>,
     *   attendance: list<array{label: string, value: string}>
     * }|null
     */
    public ?array $nowEarningBreakdown = null;

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function mount(PayPeriodService $periods): void
    {
        $this->authorize('payroll.view');

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            throw new RuntimeException('Select a company.');
        }

        $company = Company::query()->findOrFail($companyId);
        $now = Carbon::now(config('app.timezone'));
        $period = $periods->ensure($company, (int) $now->year, (int) $now->month);
        $this->payPeriodId = (string) $period->id;
    }

    public function openNowEarning(int $employmentId, ProvisionalEarningsService $earnings): void
    {
        $this->authorize('payroll.view');

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            throw new RuntimeException('Select a company.');
        }

        $period = PayPeriod::query()
            ->where('company_id', $companyId)
            ->findOrFail((int) $this->payPeriodId);

        $employment = Employment::query()->with('person')->findOrFail($employmentId);
        abort_unless((int) $employment->company_id === (int) $companyId, 404);

        $this->breakdownEmploymentId = $employmentId;
        $this->breakdownEmployeeLabel = trim(
            ($employment->employee_no ?? '').' — '.($employment->person?->name_with_initials ?? ''),
        );
        $this->nowEarningBreakdown = $earnings->nowEarningBreakdown($employment, $period);
    }

    public function closeNowEarning(): void
    {
        $this->breakdownEmploymentId = null;
        $this->nowEarningBreakdown = null;
        $this->breakdownEmployeeLabel = '';
    }

    public function render(ProvisionalEarningsService $earnings): View
    {
        $this->authorize('payroll.view');

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            throw new RuntimeException('Select a company.');
        }

        $periods = PayPeriod::query()
            ->where('company_id', $companyId)
            ->orderByDesc('start_date')
            ->get();

        $rows = [];
        if ($this->payPeriodId !== '') {
            $period = PayPeriod::query()
                ->where('company_id', $companyId)
                ->find((int) $this->payPeriodId);
            if ($period !== null) {
                $rows = $earnings->rowsForPeriod($period);
            }
        }

        return view('payroll::livewire.current-earnings-index', [
            'periods' => $periods,
            'rows' => $rows,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Current earnings',
            'moduleNav' => PayrollNav::items('current-earnings'),
        ]);
    }
}
