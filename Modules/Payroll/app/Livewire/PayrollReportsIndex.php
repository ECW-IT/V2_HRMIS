<?php

namespace Modules\Payroll\Livewire;

use App\Support\Company\CompanyContext;
use App\Support\MoneyDisplay;
use App\Support\Reports\ReportEmploymentFilter;
use App\Support\Reports\ReportsNav;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CoreHr\Support\OrgUnitOptions;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Enums\PayRunEmployeeStatus;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exceptions\ReportNotAvailable;
use Modules\Payroll\Exports\EpfExport;
use Modules\Payroll\Exports\EtfExport;
use Modules\Payroll\Exports\PayRunSummaryExport;
use Modules\Payroll\Exports\SimplePayrollReportExport;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Reports\BankListReport;
use Modules\Payroll\Reports\EpfReport;
use Modules\Payroll\Reports\EtfReport;
use Modules\Payroll\Reports\PayRunSummaryReport;
use Modules\Payroll\Reports\PaysheetReport;
use Modules\Payroll\Reports\ReportAccess;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayrollReportsIndex extends Component
{
    public const TYPES = [
        'summary' => 'Payroll Summary',
        'reconciliation' => 'Payroll Reconciliation',
        'employee_payroll' => 'Employee Payroll',
        'allowance' => 'Allowance Report (Selected Type)',
        'deduction' => 'Deduction Report (Selected Type)',
        'ot' => 'OT Payment Report',
        'epf_etf' => 'EPF / ETF Reports',
        'salary_cash_bank' => 'Salary Report (Cash | Bank)',
        'payslips' => 'Pay slips',
    ];

    public string $reportType = 'summary';

    public string $payRunId = '';

    public string $componentCode = '';

    public string $monthFrom = '';

    public string $monthTo = '';

    public string|int|null $employmentId = null;

    public string $callingName = '';

    public string|int|null $departmentId = null;

    public ?string $error = null;

    public string $reportTitle = '';

    /** @var list<string> */
    public array $headings = [];

    /** @var list<list<mixed>> */
    public array $rows = [];

    /** @var array<string, string>|null */
    public ?array $employeeDetails = null;

    /** @var list<string> */
    public array $selectedPayslipIds = [];

    #[Locked]
    public string $displayedReportType = '';

    public function mount(): void
    {
        $this->authorize('payroll.view');
        CompanyContext::ensureSoleSelected();

        $latest = $this->payRuns()->first();
        if ($latest !== null) {
            $this->payRunId = (string) $latest->id;
            $ym = sprintf('%04d-%02d', (int) $latest->payPeriod->year, (int) $latest->payPeriod->month);
            $this->monthTo = $ym;
            $this->monthFrom = $ym;
        } else {
            $now = now(config('app.timezone'));
            $this->monthTo = $now->format('Y-m');
            $this->monthFrom = $now->copy()->subMonths(2)->format('Y-m');
        }
    }

    public function selectReport(string $type): void
    {
        if (! array_key_exists($type, self::TYPES)) {
            return;
        }

        $this->reportType = $type;
        $this->resetReportFilters();
    }

    public function updatedReportType(string $type): void
    {
        if (! array_key_exists($type, self::TYPES)) {
            $this->reportType = 'summary';
        }

        $this->resetReportFilters();
    }

    public function updatedPayRunId(): void
    {
        $this->selectedPayslipIds = [];
        $this->clearResult();
    }

    public function selectAllPayslips(ReportAccess $access): void
    {
        $this->authorize('payroll.export');
        $this->error = null;

        if ($this->payRunId === '') {
            $this->selectedPayslipIds = [];

            return;
        }

        $run = PayRun::query()->find((int) $this->payRunId);
        if ($run === null) {
            $this->selectedPayslipIds = [];

            return;
        }

        $this->selectedPayslipIds = $access->okEmployees($run, null, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt())
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }

    public function clearPayslipSelection(): void
    {
        $this->selectedPayslipIds = [];
    }

    public function updatedComponentCode(): void
    {
        $this->clearResult();
    }

    public function updatedMonthFrom(): void
    {
        $this->clearResult();
    }

    public function updatedMonthTo(): void
    {
        $this->clearResult();
    }

    public function updatedEmploymentId(): void
    {
        $this->employeeDetails = null;
        $this->clearResult();
    }

    public function runReport(
        PayRunSummaryReport $summary,
        PaysheetReport $paysheet,
        EpfReport $epf,
        EtfReport $etf,
        BankListReport $bankList,
        ReportAccess $access,
    ): void {
        $this->authorize('payroll.view');
        $this->error = null;

        try {
            $built = $this->build($summary, $paysheet, $epf, $etf, $bankList, $access);
            $this->reportTitle = $built['title'];
            $this->headings = $built['headings'];
            $this->rows = $built['rows'];
            $this->employeeDetails = $built['employee_details'] ?? null;
            $this->displayedReportType = $this->reportType;
        } catch (ReportNotAvailable|AuthorizationException|\InvalidArgumentException $e) {
            $this->clearResult();
            $this->error = $e->getMessage();
        }
    }

    public function downloadExcel(
        PayRunSummaryReport $summary,
        PaysheetReport $paysheet,
        EpfReport $epf,
        EtfReport $etf,
        BankListReport $bankList,
        ReportAccess $access,
    ): ?BinaryFileResponse {
        $this->authorize('payroll.export');
        $this->error = null;

        if ($this->reportType === 'payslips') {
            $this->error = 'Open a payslip from the employee list below.';

            return null;
        }

        try {
            if ($this->reportType === 'employee_payroll') {
                $built = $this->buildEmployeePayroll($access);

                return Excel::download(
                    new SimplePayrollReportExport($built['headings'], $built['rows']),
                    'employee-payroll-'.$this->monthFrom.'_'.$this->monthTo.'.xlsx',
                );
            }

            $run = $this->resolveRun($access, export: true);
            $period = $run->payPeriod;
            $ym = sprintf('%04d-%02d', (int) $period->year, (int) $period->month);

            return match ($this->reportType) {
                'summary' => Excel::download(
                    new PayRunSummaryExport($summary->build($run, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt())),
                    "payroll-summary-{$ym}.xlsx",
                ),
                'epf_etf' => Excel::download(
                    new EpfExport($epf->build($run, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt())),
                    "epf-report-{$ym}.xlsx",
                ),
                'salary_cash_bank' => $this->downloadSalaryCashBank($bankList->build($run, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt()), $ym),
                'reconciliation', 'allowance', 'deduction', 'ot' => $this->downloadSimple(
                    $this->build($summary, $paysheet, $epf, $etf, $bankList, $access),
                    $ym,
                ),
                default => null,
            };
        } catch (ReportNotAvailable|AuthorizationException|\InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return null;
        }
    }

    public function downloadEtf(EtfReport $etf, ReportAccess $access): ?BinaryFileResponse
    {
        $this->authorize('payroll.export');
        $this->error = null;

        try {
            $run = $this->resolveRun($access, export: true);
            $period = $run->payPeriod;
            $ym = sprintf('%04d-%02d', (int) $period->year, (int) $period->month);

            return Excel::download(new EtfExport($etf->build($run, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt())), "etf-report-{$ym}.xlsx");
        } catch (ReportNotAvailable|AuthorizationException|\InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return null;
        }
    }

    public function render(): View
    {
        $this->authorize('payroll.view');

        $components = collect();
        if (in_array($this->reportType, ['allowance', 'deduction'], true)) {
            $kind = $this->reportType === 'allowance' ? ComponentKind::EARNING : ComponentKind::DEDUCTION;
            $components = PayComponent::query()
                ->where('kind', $kind)
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'name'])
                ->map(fn (PayComponent $component) => [
                    'id' => $component->code,
                    'label' => $component->name !== '' ? $component->name : $component->code,
                ]);
        }

        $payslipEmployees = collect();
        if ($this->reportType === 'payslips' && $this->payRunId !== '') {
            $run = PayRun::query()->find((int) $this->payRunId);
            if ($run !== null) {
                $payslipEmployees = app(ReportAccess::class)->okEmployees(
                    $run,
                    null,
                    trim($this->callingName),
                    $this->departmentIdInt(),
                    '',
                    $this->employmentIdInt(),
                );
            }
        }

        $moneyFrom = match ($this->displayedReportType ?: $this->reportType) {
            'summary', 'epf_etf' => 4,
            'employee_payroll' => 9,
            'salary_cash_bank' => 6,
            'reconciliation' => 2,
            'allowance', 'deduction' => 4,
            'ot' => 3,
            default => null,
        };

        $displayRows = $this->rows;
        if ($moneyFrom !== null) {
            foreach ($displayRows as $rowIndex => $row) {
                foreach ($row as $column => $cell) {
                    if ($column >= $moneyFrom && ($this->displayedReportType !== 'salary_cash_bank' || $column === 6)) {
                        $displayRows[$rowIndex][$column] = MoneyDisplay::format($cell);
                    }
                }
            }
        }

        return view('payroll::livewire.payroll-reports-index', [
            'displayRows' => $displayRows,
            'reportTypes' => self::TYPES,
            'payRuns' => $this->payRuns(),
            'components' => $components,
            'payslipEmployees' => $payslipEmployees,
            'employeeOptions' => ReportEmploymentFilter::employeeOptions(CompanyContext::id()),
            'departments' => CompanyContext::id() === null ? [] : OrgUnitOptions::departments(CompanyContext::id()),
            'canExport' => auth()->user()?->can('payroll.export') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Reports',
            'title' => 'Payroll reports',
            'moduleNav' => ReportsNav::items('payroll'),
        ]);
    }

    /**
     * @return array{title: string, headings: list<string>, rows: list<list<mixed>>, employee_details?: array<string, string>|null}
     */
    private function build(
        PayRunSummaryReport $summary,
        PaysheetReport $paysheet,
        EpfReport $epf,
        EtfReport $etf,
        BankListReport $bankList,
        ReportAccess $access,
    ): array {
        if ($this->reportType === 'payslips') {
            throw new \InvalidArgumentException('Open a payslip from the employee list below.');
        }

        if ($this->reportType === 'employee_payroll') {
            return $this->buildEmployeePayroll($access);
        }

        $run = $this->resolveRun($access, export: false);
        $label = self::TYPES[$this->reportType];
        $period = $run->payPeriod;
        $ym = sprintf('%04d-%02d', (int) $period->year, (int) $period->month);
        $title = "{$label} — {$ym}";

        return match ($this->reportType) {
            'summary' => $this->previewFromSummary($summary->build($run, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt()), $title),
            'epf_etf' => $this->previewFromEpf($epf->build($run, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt()), $title),
            'salary_cash_bank' => $this->previewSalaryCashBank($bankList->build($run, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt()), $title),
            'reconciliation' => [
                'title' => $title,
                'headings' => ['Emp no', 'Name', 'Gross', 'Deductions', 'Net'],
                'rows' => $this->reconciliationRows($run, $access),
            ],
            'allowance' => $this->componentReport($run, $access, ComponentKind::EARNING, $title, 'Allowance type'),
            'deduction' => $this->componentReport($run, $access, ComponentKind::DEDUCTION, $title, 'Deduction type'),
            'ot' => [
                'title' => $title,
                'headings' => ['Emp no', 'Name', 'OT hours', 'OT amount'],
                'rows' => $this->otRows($run, $access),
            ],
            default => throw new \InvalidArgumentException('Unknown report type.'),
        };
    }

    /**
     * @return array{title: string, headings: list<string>, rows: list<list<mixed>>, employee_details: array<string, string>|null}
     */
    private function buildEmployeePayroll(ReportAccess $access): array
    {
        [$fromYear, $fromMonth] = $this->parseMonth($this->monthFrom, 'From month');
        [$toYear, $toMonth] = $this->parseMonth($this->monthTo, 'To month');
        $fromKey = ($fromYear * 100) + $fromMonth;
        $toKey = ($toYear * 100) + $toMonth;
        if ($fromKey > $toKey) {
            throw new \InvalidArgumentException('From month must be on or before to month.');
        }

        $user = auth()->user();

        $query = PayRunEmployee::query()
            ->with(['payRun.payPeriod', 'designation', 'orgUnit', 'lines', 'employment'])
            ->where('status', PayRunEmployeeStatus::OK)
            ->whereHas('payRun', function ($q) use ($user, $fromKey, $toKey): void {
                $q->whereIn('status', [
                    PayRunStatus::CALCULATED,
                    PayRunStatus::APPROVED,
                    PayRunStatus::LOCKED,
                ])->whereHas('payPeriod', function ($period) use ($fromKey, $toKey): void {
                    $period->whereRaw('(year * 100 + month) >= ?', [$fromKey])
                        ->whereRaw('(year * 100 + month) <= ?', [$toKey]);
                });

                if ($user !== null && ! $user->all_companies) {
                    $companyIds = $user->companies()->pluck('companies.id');
                    $q->whereIn('company_id', $companyIds);
                }
            })
            ->orderBy('employee_no');

        ReportEmploymentFilter::constrainPayRunEmployees(
            $query,
            trim($this->callingName),
            $this->departmentIdInt(),
            '',
            $this->employmentIdInt(),
        );

        $employees = $query->get()->sortBy(function (PayRunEmployee $row) {
            $period = $row->payRun?->payPeriod;

            return sprintf(
                '%04d-%02d-%s',
                (int) ($period?->year ?? 0),
                (int) ($period?->month ?? 0),
                $row->employee_no,
            );
        })->values();

        foreach ($employees->pluck('payRun')->unique('id')->filter() as $run) {
            $access->assertCanView($run, $user);
        }

        [$allowanceColumns, $deductionColumns] = $this->employeePayrollComponentColumns($employees);

        $rows = [];
        foreach ($employees as $employee) {
            $period = $employee->payRun?->payPeriod;
            $month = $period === null
                ? ''
                : sprintf('%04d-%02d', (int) $period->year, (int) $period->month);
            $row = [
                $month,
                $employee->employee_no,
                $employee->name,
                $employee->designation?->name ?? '',
                $employee->orgUnit?->name ?? '',
                $employee->epf_no ?? '',
                number_format((float) $employee->expected_days, 1, '.', ''),
                number_format((float) $employee->credited_days, 2, '.', ''),
                number_format(((int) $employee->ot_minutes) / 60, 2, '.', ''),
            ];
            foreach ($allowanceColumns as $code => $_) {
                $row[] = $access->lineAmount($employee, $code);
            }
            $row[] = $access->money((string) $employee->gross_sheet1);
            foreach ($deductionColumns as $code => $_) {
                $row[] = $access->lineAmount($employee, $code);
            }
            $row[] = $access->money((string) $employee->total_deductions);
            $row[] = $access->money((string) $employee->net_pay);
            $rows[] = $row;
        }

        $title = 'Employee Payroll — '.$this->monthFrom.' to '.$this->monthTo;
        $details = null;
        if ($this->employmentIdInt() !== null) {
            $latest = $employees->last();
            if ($latest !== null) {
                $employment = $latest->employment;
                $details = [
                    'employee_no' => (string) $latest->employee_no,
                    'name' => (string) $latest->name,
                    'designation' => (string) ($latest->designation?->name ?? '—'),
                    'org_unit' => (string) ($latest->orgUnit?->name ?? '—'),
                    'epf_no' => (string) ($latest->epf_no ?: '—'),
                    'hire_date' => $employment?->hire_date?->toDateString() ?? '—',
                    'appointment_date' => ($employment?->appointment_date ?? $employment?->hire_date)?->toDateString() ?? '—',
                    'basic_salary' => $access->money((string) $latest->basic_salary),
                    'payment' => $latest->is_cash ? 'Cash' : 'Bank',
                    'months_shown' => (string) $employees->count(),
                ];
                $title .= ' — '.$latest->employee_no.' '.$latest->name;
            }
        }

        return [
            'title' => $title,
            'headings' => array_merge(
                [
                    'Month',
                    'Emp no',
                    'Name',
                    'Designation',
                    'Org unit',
                    'EPF no.',
                    'Expected days',
                    'Credited days',
                    'OT hours',
                ],
                array_values($allowanceColumns),
                ['Gross'],
                array_values($deductionColumns),
                ['Deductions', 'Net'],
            ),
            'rows' => $rows,
            'employee_details' => $details,
        ];
    }

    /**
     * @param  Collection<int, PayRunEmployee>  $employees
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function employeePayrollComponentColumns(Collection $employees): array
    {
        $codes = [];
        foreach ($employees as $employee) {
            foreach ($employee->lines as $line) {
                if ($line->kind !== ComponentKind::EARNING && $line->kind !== ComponentKind::DEDUCTION) {
                    continue;
                }
                if (bccomp((string) $line->amount, '0.00', 2) === 0) {
                    continue;
                }
                $codes[$line->code] = true;
            }
        }

        if ($codes === []) {
            return [[], []];
        }

        $catalogue = PayComponent::query()
            ->whereIn('code', array_keys($codes))
            ->get()
            ->keyBy('code');

        $allowances = [];
        $deductions = [];
        foreach ($catalogue->sortBy(fn (PayComponent $c) => sprintf('%06d', (int) $c->display_order)) as $component) {
            if ($component->kind === ComponentKind::EARNING) {
                $allowances[$component->code] = $component->name !== '' ? $component->name : $component->code;
            }
            if ($component->kind === ComponentKind::DEDUCTION) {
                $deductions[$component->code] = $component->name !== '' ? $component->name : $component->code;
            }
        }

        return [$allowances, $deductions];
    }

    /** @return array{0: int, 1: int} */
    private function parseMonth(string $value, string $label): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $value, $matches)) {
            throw new \InvalidArgumentException("{$label} is required.");
        }

        $month = (int) $matches[2];
        if ($month < 1 || $month > 12) {
            throw new \InvalidArgumentException("{$label} is invalid.");
        }

        return [(int) $matches[1], $month];
    }

    private function resolveRun(ReportAccess $access, bool $export): PayRun
    {
        if ($this->payRunId === '') {
            throw new \InvalidArgumentException('Select a pay run.');
        }

        $run = PayRun::query()->with('payPeriod')->findOrFail((int) $this->payRunId);
        $user = auth()->user();
        $access->assertCanView($run, $user);
        if ($export) {
            $access->assertCanExport($run, $user);
        }

        return $run;
    }

    /** @return Collection<int, PayRun> */
    private function payRuns(): Collection
    {
        return PayRun::query()
            ->with('payPeriod')
            ->orderByDesc('id')
            ->limit(36)
            ->get();
    }

    private function departmentIdInt(): ?int
    {
        if ($this->departmentId === null || $this->departmentId === '') {
            return null;
        }

        return (int) $this->departmentId;
    }

    private function employmentIdInt(): ?int
    {
        if ($this->employmentId === null || $this->employmentId === '') {
            return null;
        }

        return (int) $this->employmentId;
    }

    private function resetReportFilters(): void
    {
        $this->componentCode = '';
        $this->selectedPayslipIds = [];
        $this->employeeDetails = null;
        $this->clearResult();
    }

    private function clearResult(): void
    {
        $this->error = null;
        $this->reportTitle = '';
        $this->headings = [];
        $this->rows = [];
        $this->employeeDetails = null;
    }

    /**
     * @param  array{title: string, headings: list<string>, rows: list<list<mixed>>}  $built
     */
    private function downloadSimple(array $built, string $ym): BinaryFileResponse
    {
        $slug = str_replace('_', '-', $this->reportType);
        $suffix = $this->componentCode !== '' ? "-{$this->componentCode}" : '';

        return Excel::download(
            new SimplePayrollReportExport($built['headings'], $built['rows']),
            "{$slug}{$suffix}-{$ym}.xlsx",
        );
    }

    /** @param  array{bank: list<array<string, mixed>>, cash: list<array<string, mixed>>}  $data */
    private function downloadSalaryCashBank(array $data, string $ym): BinaryFileResponse
    {
        $preview = $this->previewSalaryCashBank($data, '');

        return Excel::download(
            new SimplePayrollReportExport($preview['headings'], $preview['rows']),
            "salary-cash-bank-{$ym}.xlsx",
        );
    }

    /**
     * @param  array{earning_columns: array<string, string>, deduction_columns: array<string, string>, rows: list<array<string, mixed>>, totals: array<string, string>}  $report
     * @return array{title: string, headings: list<string>, rows: list<list<mixed>>}
     */
    private function previewFromSummary(array $report, string $title): array
    {
        $export = new PayRunSummaryExport($report);

        return [
            'title' => $title,
            'headings' => $export->headings(),
            'rows' => $export->array(),
        ];
    }

    /**
     * @param  array{rows: list<array<string, mixed>>}  $report
     * @return array{title: string, headings: list<string>, rows: list<list<mixed>>}
     */
    private function previewFromEpf(array $report, string $title): array
    {
        $export = new EpfExport($report);

        return [
            'title' => $title.' (EPF)',
            'headings' => $export->headings(),
            'rows' => $export->array(),
        ];
    }

    /**
     * @param  array{bank: list<array<string, mixed>>, cash: list<array<string, mixed>>}  $data
     * @return array{title: string, headings: list<string>, rows: list<list<mixed>>}
     */
    private function previewSalaryCashBank(array $data, string $title): array
    {
        $rows = [];
        foreach ($data['bank'] as $row) {
            $rows[] = [
                'Bank',
                $row['employee_no'],
                $row['name'],
                $row['bank_code'] ?? '',
                $row['branch_code'] ?? '',
                $row['account_no'] ?? '',
                $row['account_name'] ?? '',
                $row['amount'],
                $row['reference'] ?? '',
            ];
        }
        foreach ($data['cash'] as $row) {
            $rows[] = [
                'Cash',
                $row['employee_no'],
                $row['name'],
                $row['bank_code'] ?? '',
                $row['branch_code'] ?? '',
                $row['account_no'] ?? '',
                $row['account_name'] ?? '',
                $row['amount'],
                $row['reference'] ?? '',
            ];
        }

        return [
            'title' => $title,
            'headings' => ['Channel', 'Employee no.', 'Name', 'Bank code', 'Branch code', 'Account no.', 'Account name', 'Amount', 'Reference'],
            'rows' => $rows,
        ];
    }

    /** @return list<list<mixed>> */
    private function reconciliationRows(PayRun $run, ReportAccess $access): array
    {
        $rows = [];
        foreach ($access->okEmployees($run, null, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt()) as $employee) {
            $gross = $access->money((string) $employee->gross_sheet1);
            $net = $access->money((string) $employee->net_pay);
            $deductions = $access->money(bcsub($gross, $net, 2));
            $rows[] = [
                $employee->employee_no,
                $employee->name,
                $gross,
                $deductions,
                $net,
            ];
        }

        return $rows;
    }

    /**
     * @return array{title: string, headings: list<string>, rows: list<list<mixed>>}
     */
    private function componentReport(
        PayRun $run,
        ReportAccess $access,
        ComponentKind $kind,
        string $title,
        string $typeHeading,
    ): array {
        $typeName = $this->selectedComponentName($kind);

        return [
            'title' => "{$title} — {$typeName}",
            'headings' => ['Emp no', 'Name', $typeHeading, 'Amount'],
            'rows' => $this->componentRows($run, $access, $kind, $typeName),
        ];
    }

    /** @return list<list<mixed>> */
    private function componentRows(PayRun $run, ReportAccess $access, ComponentKind $kind, string $typeName): array
    {
        $code = $this->componentCodeValue();
        $rows = [];
        foreach ($access->okEmployees($run, null, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt()) as $employee) {
            $line = $employee->lines->first(
                fn ($l) => $l->code === $code && $l->kind === $kind
            );
            if ($line === null || bccomp((string) $line->amount, '0.00', 2) === 0) {
                continue;
            }
            $rows[] = [
                $employee->employee_no,
                $employee->name,
                $typeName,
                $access->money((string) $line->amount),
            ];
        }

        return $rows;
    }

    private function selectedComponentName(ComponentKind $kind): string
    {
        $code = $this->componentCodeValue();
        if ($code === '') {
            throw new \InvalidArgumentException(
                $kind === ComponentKind::EARNING ? 'Select an allowance type.' : 'Select a deduction type.',
            );
        }

        $component = PayComponent::query()
            ->where('code', $code)
            ->where('kind', $kind)
            ->first();

        if ($component === null) {
            throw new \InvalidArgumentException(
                $kind === ComponentKind::EARNING ? 'Select an allowance type.' : 'Select a deduction type.',
            );
        }

        return $component->name !== '' ? $component->name : $component->code;
    }

    private function componentCodeValue(): string
    {
        return trim((string) $this->componentCode);
    }

    /** @return list<list<mixed>> */
    private function otRows(PayRun $run, ReportAccess $access): array
    {
        $rows = [];
        foreach ($access->okEmployees($run, null, trim($this->callingName), $this->departmentIdInt(), '', $this->employmentIdInt()) as $employee) {
            $hours = number_format(((int) $employee->ot_minutes) / 60, 2, '.', '');
            $amount = $access->lineAmount($employee, 'OT');
            if (bccomp($hours, '0.00', 2) === 0 && bccomp($amount, '0.00', 2) === 0) {
                continue;
            }
            $rows[] = [
                $employee->employee_no,
                $employee->name,
                $hours,
                $amount,
            ];
        }

        return $rows;
    }
}
