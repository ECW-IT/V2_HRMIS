<?php

namespace Modules\Payroll\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Enums\LoanStatus;
use Modules\Payroll\Exceptions\InvalidLoan;
use Modules\Payroll\Models\Loan;

final class LoanCashierSyncService
{
    public function __construct(
        private readonly LoanService $loans,
    ) {}

    /**
     * Fetch cashier loan cash movements and match to local employments.
     *
     * @return list<array{
     *   key: string,
     *   employee_no: string,
     *   employee_name: ?string,
     *   employment_id: ?int,
     *   amount: string,
     *   remark: ?string,
     *   loan_month: ?string,
     *   requested_date: string,
     *   cash_movement_id: ?int,
     *   code: string,
     *   branch_id: int,
     *   status: 'new'|'exists'|'unmatched',
     *   existing_loan_id: ?int
     * }>
     */
    public function fetch(string $monthYyyyMm, int $companyId): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $monthYyyyMm)) {
            throw new InvalidLoan('Invalid month format. Expected YYYY-MM.');
        }

        $branchId = $this->branchIdForCompany($companyId);
        $baseUrl = rtrim((string) config('payroll.cashier.base_url'), '/');
        $timeout = (int) config('payroll.cashier.timeout', 30);
        $integration = (string) config('payroll.cashier.integration_system', 'payroll');

        $response = Http::timeout($timeout)->get($baseUrl.'/cashier/cash_movement/employee-advance', [
            'branch_id' => $branchId,
            'month' => $monthYyyyMm,
            'integration_system' => $integration,
            'payment_category' => 'loan',
        ]);

        if (! $response->successful()) {
            throw new InvalidLoan('Failed to fetch data from cashier API. Status: '.$response->status());
        }

        $apiData = $response->json();
        if (! is_array($apiData) || empty($apiData['status']) || ! isset($apiData['data']) || ! is_array($apiData['data'])) {
            throw new InvalidLoan('Cashier API returned invalid data.');
        }

        $rows = [];
        foreach ($apiData['data'] as $loanRecord) {
            if (! is_array($loanRecord) || ! isset($loanRecord['employees']) || ! is_array($loanRecord['employees'])) {
                continue;
            }

            $requestedDate = $this->parseDate($loanRecord['created_at'] ?? null)
                ?? now(config('app.timezone'))->toDateString();

            $loanMonth = $this->loanMonthFromRecord($loanRecord) ?? $monthYyyyMm;

            foreach ($loanRecord['employees'] as $employee) {
                if (! is_array($employee)) {
                    continue;
                }

                $employeeNo = trim((string) ($employee['employee_no'] ?? ''));
                if ($employeeNo === '') {
                    continue;
                }

                $amount = number_format((float) ($employee['amount'] ?? 0), 2, '.', '');
                $code = trim((string) ($loanRecord['code'] ?? ''));
                $cashMovementId = isset($loanRecord['id']) ? (int) $loanRecord['id'] : null;

                $employment = Employment::query()
                    ->where('company_id', $companyId)
                    ->where('employee_no', $employeeNo)
                    ->with('person')
                    ->first();

                $status = 'unmatched';
                $existingId = null;
                if ($employment !== null) {
                    $existing = $this->findExisting($employment->id, $code, $cashMovementId);
                    if ($existing !== null) {
                        $status = 'exists';
                        $existingId = (int) $existing->id;
                    } else {
                        $status = 'new';
                    }
                }

                $rows[] = [
                    'key' => $this->rowKey($employeeNo, $cashMovementId, $code, $amount),
                    'employee_no' => $employeeNo,
                    'employee_name' => $employment?->person?->name_with_initials,
                    'employment_id' => $employment?->id,
                    'amount' => $amount,
                    'remark' => isset($employee['remark'])
                        ? (string) $employee['remark']
                        : (isset($loanRecord['remarks']) ? (string) $loanRecord['remarks'] : null),
                    'loan_month' => $loanMonth,
                    'requested_date' => $requestedDate,
                    'cash_movement_id' => $cashMovementId,
                    'code' => $code,
                    'branch_id' => $branchId,
                    'status' => $status,
                    'existing_loan_id' => $existingId,
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array{
     *   employment_id: int,
     *   amount: string,
     *   requested_date: string,
     *   loan_month: string,
     *   cash_movement_id: int,
     *   code?: string,
     *   remark?: ?string,
     *   loan_type_code?: string,
     *   instalments?: int|string,
     *   branch_id: int
     * }  $row
     * @return array{success: bool, message: string, loan_id: ?int, already_synced: bool}
     */
    public function syncOne(array $row, int $companyId, User $by): array
    {
        $employmentId = (int) ($row['employment_id'] ?? 0);
        if ($employmentId <= 0) {
            return [
                'success' => false,
                'message' => 'Employee is not matched in HRMIS.',
                'loan_id' => null,
                'already_synced' => false,
            ];
        }

        $employment = Employment::query()->find($employmentId);
        if ($employment === null || (int) $employment->company_id !== $companyId) {
            return [
                'success' => false,
                'message' => 'Employment not found for this company.',
                'loan_id' => null,
                'already_synced' => false,
            ];
        }

        $code = trim((string) ($row['code'] ?? ''));
        $cashMovementId = (int) ($row['cash_movement_id'] ?? 0);
        $existing = $this->findExisting($employment->id, $code, $cashMovementId > 0 ? $cashMovementId : null);
        if ($existing !== null) {
            return [
                'success' => true,
                'message' => 'Loan already synced (ID '.$existing->id.').',
                'loan_id' => (int) $existing->id,
                'already_synced' => true,
            ];
        }

        $typeCode = trim((string) ($row['loan_type_code'] ?? ''));
        if ($typeCode === '') {
            return [
                'success' => false,
                'message' => 'Select a loan type before syncing.',
                'loan_id' => null,
                'already_synced' => false,
            ];
        }

        $instalments = (int) ($row['instalments'] ?? 0);
        if ($instalments < 1 || $instalments > 60) {
            return [
                'success' => false,
                'message' => 'Instalments must be between 1 and 60.',
                'loan_id' => null,
                'already_synced' => false,
            ];
        }

        $loanMonth = (string) ($row['loan_month'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}$/', $loanMonth)) {
            return [
                'success' => false,
                'message' => 'Loan month is missing or invalid.',
                'loan_id' => null,
                'already_synced' => false,
            ];
        }

        try {
            $loan = $this->loans->loadFromCashier($employment, [
                'loan_type_code' => $typeCode,
                'amount' => $row['amount'],
                'instalments' => $instalments,
                'first_month' => $loanMonth.'-01',
                'paid_on' => $row['requested_date'],
                'cashier_code' => $code !== '' ? $code : null,
                'cashier_cash_movement_id' => $cashMovementId > 0 ? $cashMovementId : null,
                'reason' => $row['remark'] ?? 'Synced from cashier',
                'payment_reference' => $code !== '' ? $code : null,
            ], $by);
        } catch (InvalidLoan $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'loan_id' => null,
                'already_synced' => false,
            ];
        }

        $branchId = (int) ($row['branch_id'] ?? $this->branchIdForCompany($companyId));
        if ($cashMovementId > 0) {
            $this->notifyCashierSynced($branchId, $cashMovementId, (int) $loan->id);
        }

        return [
            'success' => true,
            'message' => 'Synced successfully.',
            'loan_id' => (int) $loan->id,
            'already_synced' => false,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{success_count: int, failed_count: int, skipped_count: int, success: list<array<string, mixed>>, failed: list<array<string, mixed>>}
     */
    public function syncAll(array $rows, int $companyId, User $by): array
    {
        $results = [
            'success_count' => 0,
            'failed_count' => 0,
            'skipped_count' => 0,
            'success' => [],
            'failed' => [],
        ];

        foreach ($rows as $row) {
            if (($row['status'] ?? '') === 'unmatched') {
                $results['failed_count']++;
                $results['failed'][] = [
                    'employee_no' => $row['employee_no'] ?? null,
                    'cash_movement_id' => $row['cash_movement_id'] ?? null,
                    'error' => 'Employee is not matched in HRMIS.',
                ];

                continue;
            }

            if (($row['status'] ?? '') === 'exists') {
                $results['skipped_count']++;
                $results['success'][] = [
                    'employee_no' => $row['employee_no'] ?? null,
                    'cash_movement_id' => $row['cash_movement_id'] ?? null,
                    'loan_id' => $row['existing_loan_id'] ?? null,
                    'message' => 'Already synced.',
                    'already_synced' => true,
                ];

                continue;
            }

            $result = $this->syncOne($row, $companyId, $by);
            if ($result['success']) {
                if ($result['already_synced']) {
                    $results['skipped_count']++;
                } else {
                    $results['success_count']++;
                }
                $results['success'][] = [
                    'employee_no' => $row['employee_no'] ?? null,
                    'cash_movement_id' => $row['cash_movement_id'] ?? null,
                    'loan_id' => $result['loan_id'],
                    'message' => $result['message'],
                    'already_synced' => $result['already_synced'],
                ];
            } else {
                $results['failed_count']++;
                $results['failed'][] = [
                    'employee_no' => $row['employee_no'] ?? null,
                    'cash_movement_id' => $row['cash_movement_id'] ?? null,
                    'error' => $result['message'],
                ];
            }
        }

        return $results;
    }

    public function branchIdForCompany(int $companyId): int
    {
        $map = config('payroll.cashier.branch_by_company', []);
        if (! is_array($map)) {
            throw new InvalidLoan(
                'Cashier branch is not configured for this company. Set payroll.cashier.branch_by_company.',
            );
        }

        $branchId = (int) ($map[$companyId] ?? $map[(string) $companyId] ?? 0);
        if ($branchId <= 0) {
            throw new InvalidLoan(
                'Cashier branch is not configured for this company. Set payroll.cashier.branch_by_company.',
            );
        }

        return $branchId;
    }

    private function findExisting(int $employmentId, string $code, ?int $cashMovementId): ?Loan
    {
        if ($code !== '') {
            return Loan::query()
                ->where('employment_id', $employmentId)
                ->where('cashier_code', $code)
                ->where('status', '!=', LoanStatus::CANCELLED)
                ->first();
        }

        if ($cashMovementId !== null && $cashMovementId > 0) {
            return Loan::query()
                ->where('employment_id', $employmentId)
                ->where('cashier_cash_movement_id', $cashMovementId)
                ->where('status', '!=', LoanStatus::CANCELLED)
                ->first();
        }

        return null;
    }

    private function notifyCashierSynced(int $branchId, int $cashMovementId, int $loanId): void
    {
        $baseUrl = rtrim((string) config('payroll.cashier.base_url'), '/');
        $timeout = (int) config('payroll.cashier.timeout', 30);
        $integration = (string) config('payroll.cashier.integration_system', 'payroll');
        $url = $baseUrl.'/cashier/cash_movement/update-sync-status';

        try {
            $response = Http::asForm()
                ->timeout($timeout)
                ->acceptJson()
                ->post($url, [
                    'branch_id' => $branchId,
                    'cash_movement_id' => $cashMovementId,
                    'integration_system' => $integration,
                    'sync_status' => 'synced',
                    'sync_reference_id' => $loanId,
                    'sync_error' => null,
                ]);

            if (! $response->successful()) {
                Log::warning('Cashier loan sync status update failed', [
                    'url' => $url,
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'loan_id' => $loanId,
                    'cash_movement_id' => $cashMovementId,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Cashier loan sync status update error', [
                'url' => $url,
                'error' => $e->getMessage(),
                'loan_id' => $loanId,
                'cash_movement_id' => $cashMovementId,
            ]);
        }
    }

    /** @param  array<string, mixed>  $loanRecord */
    private function loanMonthFromRecord(array $loanRecord): ?string
    {
        if (! isset($loanRecord['advance_months']) || ! is_array($loanRecord['advance_months']) || $loanRecord['advance_months'] === []) {
            return null;
        }

        $first = reset($loanRecord['advance_months']);
        if (! is_array($first) || ! isset($first['advance_year'], $first['advance_month'])) {
            return null;
        }

        return sprintf('%04d-%02d', (int) $first['advance_year'], (int) $first['advance_month']);
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value, config('app.timezone'))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function rowKey(string $employeeNo, ?int $cashMovementId, string $code, string $amount): string
    {
        return implode('|', [
            $employeeNo,
            (string) ($cashMovementId ?? 0),
            $code,
            $amount,
        ]);
    }
}
