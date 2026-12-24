<?php

namespace Modules\Payroll\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Enums\InstalmentStatus;
use Modules\Payroll\Enums\LoanStatus;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exceptions\InvalidLoan;
use Modules\Payroll\Models\Loan;
use Modules\Payroll\Models\LoanInstalment;
use Modules\Payroll\Models\LoanType;
use Modules\Payroll\Models\PayRun;
use Modules\Workflow\Enums\ApprovalActionType;
use Modules\Workflow\Services\ApprovalService;

final class LoanService
{
    public function __construct(private readonly ApprovalService $approvals) {}

    /** $data keys: loan_type_code, amount, instalments, first_month, reason?. */
    public function request(Employment $e, array $data, User $by): Loan
    {
        $this->authorizeManage($by, (int) $e->company_id);
        $this->refuseSelf($by, $e);

        $amount = $this->money($data['amount'] ?? null);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidLoan('Loan amount must be greater than zero.');
        }

        $instalments = (int) ($data['instalments'] ?? 0);
        if ($instalments < 1 || $instalments > 60) {
            throw new InvalidLoan('Instalments must be between 1 and 60.');
        }

        $firstMonth = $this->dateString($data['first_month'] ?? '');
        $this->assertFirstMonth($firstMonth);
        $this->assertPeriodNotLockedForMonth($firstMonth);

        $type = LoanType::query()->where('code', (string) ($data['loan_type_code'] ?? ''))->where('is_active', true)->first();
        if ($type === null) {
            throw new InvalidLoan('Unknown loan type.');
        }

        $year = CarbonImmutable::parse($firstMonth)->year;

        return DB::transaction(function () use ($e, $type, $amount, $instalments, $firstMonth, $data, $by, $year) {
            $loan = Loan::query()->create([
                'company_id' => $e->company_id,
                'employment_id' => $e->id,
                'loan_type_id' => $type->id,
                'loan_no' => $this->nextLoanNo((int) $e->company_id, $year),
                'amount' => $amount,
                'instalments' => $instalments,
                'first_month' => $firstMonth,
                'reason' => $data['reason'] ?? null,
                'status' => LoanStatus::PENDING,
                'approval_request_id' => null,
                'created_by' => $by->id,
            ]);

            $request = $this->approvals->submit(
                'LOAN',
                (int) $e->company_id,
                Loan::class,
                $loan->id,
                ApprovalActionType::CREATE,
                [
                    'loan_type_code' => $type->code,
                    'amount' => $amount,
                    'instalments' => $instalments,
                    'first_month' => $firstMonth,
                    'reason' => $data['reason'] ?? null,
                ],
                $by,
                $e->id,
            );

            $loan->update(['approval_request_id' => $request->id]);

            return $loan->fresh();
        });
    }

    public function markPaid(Loan $l, string $paidOn, ?string $reference, User $by): Loan
    {
        $this->authorizePay($by, (int) $l->company_id);

        if ($l->status !== LoanStatus::APPROVED) {
            throw new InvalidLoan('Only an approved loan can be marked paid.');
        }

        $paidOn = $this->dateString($paidOn);
        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        if ($paidOn > $today) {
            throw new InvalidLoan('Payment date cannot be in the future.');
        }

        $l->update([
            'status' => LoanStatus::ACTIVE,
            'paid_on' => $paidOn,
            'payment_reference' => $reference,
        ]);

        return $l->fresh();
    }

    public function cancel(Loan $l, User $by): Loan
    {
        $this->authorizeManage($by, (int) $l->company_id);

        if (! in_array($l->status, [LoanStatus::PENDING, LoanStatus::APPROVED], true)) {
            throw new InvalidLoan('Only a pending or approved loan can be cancelled.');
        }

        return DB::transaction(function () use ($l) {
            $l->instalmentRows()->delete();
            $l->update(['status' => LoanStatus::CANCELLED]);

            return $l->fresh();
        });
    }

    /** Update a pending loan request before approval. */
    public function updatePending(Loan $l, array $data, User $by): Loan
    {
        $this->authorizeManage($by, (int) $l->company_id);

        if ($l->status !== LoanStatus::PENDING) {
            throw new InvalidLoan('Only a pending loan can be edited.');
        }

        $amount = $this->money($data['amount'] ?? null);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidLoan('Loan amount must be greater than zero.');
        }

        $instalments = (int) ($data['instalments'] ?? 0);
        if ($instalments < 1 || $instalments > 60) {
            throw new InvalidLoan('Instalments must be between 1 and 60.');
        }

        $firstMonth = $this->dateString($data['first_month'] ?? '');
        $this->assertFirstMonth($firstMonth);
        $this->assertPeriodNotLockedForMonth($firstMonth);

        $type = LoanType::query()->where('code', (string) ($data['loan_type_code'] ?? ''))->where('is_active', true)->first();
        if ($type === null) {
            throw new InvalidLoan('Unknown loan type.');
        }

        $l->update([
            'loan_type_id' => $type->id,
            'amount' => $amount,
            'instalments' => $instalments,
            'first_month' => $firstMonth,
            'reason' => $data['reason'] ?? null,
        ]);

        return $l->fresh();
    }

    /**
     * Break unpaid DUE instalments into a new ACTIVE loan schedule.
     * $data keys: amount, instalments, first_month, loan_type_code?, instalment_ids?: list<int>, reason?.
     *
     * @param  array<string, mixed>  $data
     */
    public function breakLoan(Loan $l, array $data, User $by): Loan
    {
        $this->authorizeManage($by, (int) $l->company_id);

        if ($l->status !== LoanStatus::ACTIVE) {
            throw new InvalidLoan('Only an active loan can be broken.');
        }

        $amount = $this->money($data['amount'] ?? null);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidLoan('Loan amount must be greater than zero.');
        }

        $instalments = (int) ($data['instalments'] ?? 0);
        if ($instalments < 1 || $instalments > 60) {
            throw new InvalidLoan('Instalments must be between 1 and 60.');
        }

        $firstMonth = $this->dateString($data['first_month'] ?? '');
        $this->assertFirstMonth($firstMonth);
        $this->assertPeriodNotLockedForMonth($firstMonth);

        $typeCode = (string) ($data['loan_type_code'] ?? $l->loanType?->code ?? '');
        $type = LoanType::query()->where('code', $typeCode)->where('is_active', true)->first();
        if ($type === null) {
            throw new InvalidLoan('Unknown loan type.');
        }

        $dueQuery = $l->instalmentRows()->where('status', InstalmentStatus::DUE);
        /** @var list<int>|null $selectedIds */
        $selectedIds = isset($data['instalment_ids']) && is_array($data['instalment_ids'])
            ? array_values(array_map('intval', $data['instalment_ids']))
            : null;

        if ($selectedIds !== null) {
            if ($selectedIds === []) {
                throw new InvalidLoan('Select at least one unpaid instalment.');
            }
            $dueQuery->whereIn('id', $selectedIds);
        }

        $dueRows = $dueQuery->orderBy('due_month')->orderBy('sequence')->get();
        if ($dueRows->isEmpty()) {
            throw new InvalidLoan('There are no unpaid instalments to break.');
        }

        if ($selectedIds !== null && $dueRows->count() !== count(array_unique($selectedIds))) {
            throw new InvalidLoan('One or more selected instalments are not due on this loan.');
        }

        $dueTotal = $this->money($dueRows->sum('amount'));
        if (bccomp($amount, $dueTotal, 2) !== 0) {
            throw new InvalidLoan('Break amount must equal the selected unpaid total ('.$dueTotal.').');
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Broken from loan '.$l->loan_no;
        }

        $year = CarbonImmutable::parse($firstMonth)->year;

        return DB::transaction(function () use ($l, $type, $amount, $instalments, $firstMonth, $reason, $dueRows, $by, $year) {
            foreach ($dueRows as $row) {
                $row->update([
                    'status' => InstalmentStatus::WAIVED,
                    'note' => $reason,
                ]);
            }

            if (! $l->instalmentRows()->where('status', InstalmentStatus::DUE)->exists()) {
                $l->update(['status' => LoanStatus::SETTLED]);
            }

            $newLoan = Loan::query()->create([
                'company_id' => $l->company_id,
                'employment_id' => $l->employment_id,
                'loan_type_id' => $type->id,
                'loan_no' => $this->nextLoanNo((int) $l->company_id, $year),
                'amount' => $amount,
                'instalments' => $instalments,
                'first_month' => $firstMonth,
                'reason' => $reason,
                'status' => LoanStatus::ACTIVE,
                'approval_request_id' => null,
                'paid_on' => CarbonImmutable::now(config('app.timezone'))->toDateString(),
                'payment_reference' => null,
                'created_by' => $by->id,
            ]);

            foreach ($this->schedule($amount, $instalments, $firstMonth) as $row) {
                $newLoan->instalmentRows()->create([
                    'sequence' => $row['sequence'],
                    'due_month' => $row['due_month'],
                    'amount' => $row['amount'],
                    'status' => InstalmentStatus::DUE,
                    'pay_run_id' => null,
                    'note' => null,
                ]);
            }

            return $newLoan->fresh(['instalmentRows']);
        });
    }

    /**
     * Combine unpaid DUE instalments across an employee's active loans into one new ACTIVE loan.
     * $data keys: amount, instalments, first_month, loan_type_code?, instalment_ids: list<int>, reason?, reference?, document_path?.
     *
     * @param  array<string, mixed>  $data
     */
    public function combineLoans(Employment $e, array $data, User $by): Loan
    {
        $this->authorizeManage($by, (int) $e->company_id);

        $amount = $this->money($data['amount'] ?? null);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidLoan('Loan amount must be greater than zero.');
        }

        $instalments = (int) ($data['instalments'] ?? 0);
        if ($instalments < 1 || $instalments > 60) {
            throw new InvalidLoan('Instalments must be between 1 and 60.');
        }

        $firstMonth = $this->dateString($data['first_month'] ?? '');
        $this->assertFirstMonth($firstMonth);
        $this->assertPeriodNotLockedForMonth($firstMonth);

        $typeCode = (string) ($data['loan_type_code'] ?? 'STAFF');
        $type = LoanType::query()->where('code', $typeCode)->where('is_active', true)->first();
        if ($type === null) {
            throw new InvalidLoan('Unknown loan type.');
        }

        /** @var list<int> $selectedIds */
        $selectedIds = array_values(array_unique(array_map('intval', $data['instalment_ids'] ?? [])));
        if (count($selectedIds) < 2) {
            throw new InvalidLoan('Select at least two unpaid instalments to combine.');
        }

        $dueRows = LoanInstalment::query()
            ->whereIn('id', $selectedIds)
            ->where('status', InstalmentStatus::DUE)
            ->whereHas('loan', function ($q) use ($e) {
                $q->where('employment_id', $e->id)
                    ->where('status', LoanStatus::ACTIVE);
            })
            ->orderBy('due_month')
            ->orderBy('sequence')
            ->get();

        if ($dueRows->count() !== count($selectedIds)) {
            throw new InvalidLoan('One or more selected instalments are not unpaid on this employee.');
        }

        $loanIds = $dueRows->pluck('loan_id')->unique()->values();
        if ($loanIds->count() < 2) {
            throw new InvalidLoan('Select unpaid instalments from at least two loans.');
        }

        $dueTotal = $this->money($dueRows->sum('amount'));
        if (bccomp($amount, $dueTotal, 2) !== 0) {
            throw new InvalidLoan('Combine amount must equal the selected unpaid total ('.$dueTotal.').');
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Combined from loans '.$loanIds->implode(', ');
        }

        $reference = isset($data['reference']) && trim((string) $data['reference']) !== ''
            ? trim((string) $data['reference'])
            : null;

        $documentPath = isset($data['document_path']) && is_string($data['document_path']) && $data['document_path'] !== ''
            ? $data['document_path']
            : null;

        $year = CarbonImmutable::parse($firstMonth)->year;

        return DB::transaction(function () use ($e, $type, $amount, $instalments, $firstMonth, $reason, $reference, $documentPath, $dueRows, $loanIds, $by, $year) {
            foreach ($dueRows as $row) {
                $row->update([
                    'status' => InstalmentStatus::COMBINED,
                    'note' => 'Combined',
                ]);
            }

            foreach ($loanIds as $oldLoanId) {
                $oldLoan = Loan::query()->find($oldLoanId);
                if ($oldLoan === null) {
                    continue;
                }

                if (! $oldLoan->instalmentRows()->where('status', InstalmentStatus::DUE)->exists()) {
                    $oldLoan->update(['status' => LoanStatus::SETTLED]);
                }
            }

            $newLoan = Loan::query()->create([
                'company_id' => $e->company_id,
                'employment_id' => $e->id,
                'loan_type_id' => $type->id,
                'loan_no' => $this->nextLoanNo((int) $e->company_id, $year),
                'amount' => $amount,
                'instalments' => $instalments,
                'first_month' => $firstMonth,
                'reason' => $reason,
                'status' => LoanStatus::ACTIVE,
                'approval_request_id' => null,
                'paid_on' => CarbonImmutable::now(config('app.timezone'))->toDateString(),
                'payment_reference' => $reference,
                'document_path' => $documentPath,
                'created_by' => $by->id,
            ]);

            foreach ($this->schedule($amount, $instalments, $firstMonth) as $row) {
                $newLoan->instalmentRows()->create([
                    'sequence' => $row['sequence'],
                    'due_month' => $row['due_month'],
                    'amount' => $row['amount'],
                    'status' => InstalmentStatus::DUE,
                    'pay_run_id' => null,
                    'note' => null,
                ]);
            }

            foreach ($dueRows as $row) {
                $row->update(['note' => 'Combined into loan '.$newLoan->loan_no]);
            }

            return $newLoan->fresh(['instalmentRows']);
        });
    }

    /** Builds the schedule: equal instalments, the remainder on the last. */
    public function schedule(string $amount, int $instalments, string $firstMonth): array
    {
        $amount = $this->money($amount);
        $firstMonth = $this->dateString($firstMonth);
        $base = bcdiv($amount, (string) $instalments, 2); // floor via bcdiv scale 2
        $rows = [];
        $allocated = '0.00';
        $cursor = CarbonImmutable::parse($firstMonth)->startOfMonth();

        for ($i = 1; $i <= $instalments; $i++) {
            if ($i === $instalments) {
                $rowAmount = bcsub($amount, $allocated, 2);
            } else {
                $rowAmount = $base;
                $allocated = bcadd($allocated, $base, 2);
            }

            $rows[] = [
                'sequence' => $i,
                'due_month' => $cursor->toDateString(),
                'amount' => $rowAmount,
            ];
            $cursor = $cursor->addMonthNoOverflow();
        }

        return $rows;
    }

    /** Grace month: the DUE instalment of that month becomes MOVED and a new DUE instalment of the same amount is added one month after the last. */
    public function grace(Loan $l, string $month, string $reason, User $by): Loan
    {
        $this->authorizeManage($by, (int) $l->company_id);

        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidLoan('A reason of at least 5 characters is required.');
        }

        $month = CarbonImmutable::parse($this->dateString($month))->startOfMonth()->toDateString();
        $this->assertPeriodNotLockedForMonth($month);

        $instalment = $l->instalmentRows()
            ->whereDate('due_month', $month)
            ->where('status', InstalmentStatus::DUE)
            ->first();

        if ($instalment === null) {
            throw new InvalidLoan('There is no due instalment for that month.');
        }

        return DB::transaction(function () use ($l, $instalment, $reason) {
            $instalment->update([
                'status' => InstalmentStatus::MOVED,
                'note' => $reason,
            ]);

            $last = $l->instalmentRows()->orderByDesc('due_month')->orderByDesc('sequence')->first();
            $nextMonth = CarbonImmutable::parse($this->dateString($last->due_month))->addMonthNoOverflow()->toDateString();
            $nextSequence = ((int) $l->instalmentRows()->max('sequence')) + 1;

            $l->instalmentRows()->create([
                'sequence' => $nextSequence,
                'due_month' => $nextMonth,
                'amount' => $instalment->amount,
                'status' => InstalmentStatus::DUE,
                'pay_run_id' => null,
                'note' => null,
            ]);

            return $l->fresh(['instalmentRows']);
        });
    }

    /** DUE instalments of ACTIVE loans of the employment with due_month on or before the period's month. */
    public function dueFor(int $employmentId, PayPeriod $p): Collection
    {
        $monthEnd = CarbonImmutable::parse($this->dateString($p->start_date))->startOfMonth()->toDateString();

        return LoanInstalment::query()
            ->where('status', InstalmentStatus::DUE)
            ->whereDate('due_month', '<=', $monthEnd)
            ->whereHas('loan', function ($q) use ($employmentId) {
                $q->where('employment_id', $employmentId)
                    ->where('status', LoanStatus::ACTIVE);
            })
            ->orderBy('due_month')
            ->orderBy('sequence')
            ->get();
    }

    public function outstanding(Loan $l): string
    {
        $sum = $l->instalmentRows()
            ->where('status', InstalmentStatus::DUE)
            ->sum('amount');

        return $this->money($sum);
    }

    public function markApproved(Loan $l, int $approvalRequestId): void
    {
        DB::transaction(function () use ($l, $approvalRequestId) {
            $l->update([
                'status' => LoanStatus::ACTIVE,
                'approval_request_id' => $approvalRequestId,
                'paid_on' => CarbonImmutable::now(config('app.timezone'))->toDateString(),
            ]);

            foreach ($this->schedule((string) $l->amount, (int) $l->instalments, $this->dateString($l->first_month)) as $row) {
                $l->instalmentRows()->create([
                    'sequence' => $row['sequence'],
                    'due_month' => $row['due_month'],
                    'amount' => $row['amount'],
                    'status' => InstalmentStatus::DUE,
                    'pay_run_id' => null,
                    'note' => null,
                ]);
            }
        });
    }

    public function markRejected(Loan $l): void
    {
        if ($l->status === LoanStatus::PENDING) {
            $l->update(['status' => LoanStatus::REJECTED]);
        }
    }

    /**
     * Opening import: create an ACTIVE loan with the given unpaid DUE instalments.
     * $data keys: loan_type_code?, amount, instalments: list{due_month, amount}, paid_on?, reason?.
     *
     * @param  array<string, mixed>  $data
     */
    public function loadOpening(Employment $e, array $data, User $by): Loan
    {
        $this->authorizeManage($by, (int) $e->company_id);

        $amount = $this->money($data['amount'] ?? null);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidLoan('Loan amount must be greater than zero.');
        }

        /** @var list<array{due_month: string, amount: string}> $rows */
        $rows = $data['instalments'] ?? [];
        if ($rows === []) {
            throw new InvalidLoan('Opening loan requires at least one unpaid instalment.');
        }

        $typeCode = (string) ($data['loan_type_code'] ?? 'STAFF');
        $type = LoanType::query()->where('code', $typeCode)->where('is_active', true)->first();
        if ($type === null) {
            throw new InvalidLoan('Unknown loan type.');
        }

        $firstMonth = $this->dateString($rows[0]['due_month']);
        $year = CarbonImmutable::parse($firstMonth)->year;
        $paidOn = isset($data['paid_on']) ? $this->dateString($data['paid_on']) : $firstMonth;

        return DB::transaction(function () use ($e, $type, $amount, $rows, $firstMonth, $paidOn, $data, $by, $year) {
            $loan = Loan::query()->create([
                'company_id' => $e->company_id,
                'employment_id' => $e->id,
                'loan_type_id' => $type->id,
                'loan_no' => $this->nextLoanNo((int) $e->company_id, $year),
                'amount' => $amount,
                'instalments' => count($rows),
                'first_month' => $firstMonth,
                'reason' => $data['reason'] ?? 'Opening data from legacy payroll',
                'status' => LoanStatus::ACTIVE,
                'approval_request_id' => null,
                'paid_on' => $paidOn,
                'payment_reference' => null,
                'created_by' => $by->id,
            ]);

            $seq = 1;
            foreach ($rows as $row) {
                $loan->instalmentRows()->create([
                    'sequence' => $seq++,
                    'due_month' => $this->dateString($row['due_month']),
                    'amount' => $this->money($row['amount']),
                    'status' => InstalmentStatus::DUE,
                    'pay_run_id' => null,
                    'note' => null,
                ]);
            }

            return $loan->fresh(['instalmentRows']);
        });
    }

    /**
     * Cashier sync: create an ACTIVE loan (cash already paid) with a repayment schedule.
     *
     * @param  array{
     *   loan_type_code: string,
     *   amount: string|float|int,
     *   instalments: int,
     *   first_month: string,
     *   paid_on: string,
     *   cashier_code?: ?string,
     *   cashier_cash_movement_id?: ?int,
     *   reason?: ?string,
     *   payment_reference?: ?string
     * }  $data
     */
    public function loadFromCashier(Employment $e, array $data, User $by): Loan
    {
        $this->authorizeManage($by, (int) $e->company_id);

        $amount = $this->money($data['amount'] ?? null);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidLoan('Loan amount must be greater than zero.');
        }

        $instalments = (int) ($data['instalments'] ?? 0);
        if ($instalments < 1 || $instalments > 60) {
            throw new InvalidLoan('Instalments must be between 1 and 60.');
        }

        $typeCode = trim((string) ($data['loan_type_code'] ?? ''));
        if ($typeCode === '') {
            throw new InvalidLoan('Select a loan type before syncing.');
        }

        $type = LoanType::query()->where('code', $typeCode)->where('is_active', true)->first();
        if ($type === null) {
            throw new InvalidLoan('Unknown loan type.');
        }

        $firstMonth = $this->dateString($data['first_month'] ?? '');
        $parsedFirst = CarbonImmutable::parse($firstMonth);
        if ($parsedFirst->day !== 1) {
            throw new InvalidLoan('First month must be the first day of a month.');
        }
        $this->assertPeriodNotLockedForMonth($firstMonth);

        $paidOn = $this->dateString($data['paid_on'] ?? '');
        if ($paidOn === '') {
            throw new InvalidLoan('A payment date is required.');
        }

        $code = isset($data['cashier_code']) ? trim((string) $data['cashier_code']) : '';
        $code = $code !== '' ? $code : null;
        $cashMovementId = isset($data['cashier_cash_movement_id']) ? (int) $data['cashier_cash_movement_id'] : 0;

        if ($code !== null) {
            $existing = Loan::query()
                ->where('employment_id', $e->id)
                ->where('cashier_code', $code)
                ->where('status', '!=', LoanStatus::CANCELLED)
                ->first();
            if ($existing !== null) {
                throw new InvalidLoan('A loan with this cashier code already exists for the employee.');
            }
        } elseif ($cashMovementId > 0) {
            $existing = Loan::query()
                ->where('employment_id', $e->id)
                ->where('cashier_cash_movement_id', $cashMovementId)
                ->where('status', '!=', LoanStatus::CANCELLED)
                ->first();
            if ($existing !== null) {
                throw new InvalidLoan('A loan with this cashier movement already exists for the employee.');
            }
        }

        $reference = isset($data['payment_reference']) ? trim((string) $data['payment_reference']) : '';
        if ($reference === '' && $code !== null) {
            $reference = $code;
        }
        if (strlen($reference) > 50) {
            $reference = substr($reference, 0, 50);
        }

        $reason = isset($data['reason']) ? trim((string) $data['reason']) : '';
        if ($reason === '') {
            $reason = 'Synced from cashier';
        }
        if (strlen($reason) > 255) {
            $reason = substr($reason, 0, 255);
        }

        $year = $parsedFirst->year;

        return DB::transaction(function () use ($e, $type, $amount, $instalments, $firstMonth, $paidOn, $code, $cashMovementId, $reference, $reason, $by, $year) {
            $loan = Loan::query()->create([
                'company_id' => $e->company_id,
                'employment_id' => $e->id,
                'loan_type_id' => $type->id,
                'loan_no' => $this->nextLoanNo((int) $e->company_id, $year),
                'amount' => $amount,
                'instalments' => $instalments,
                'first_month' => $firstMonth,
                'reason' => $reason,
                'status' => LoanStatus::ACTIVE,
                'approval_request_id' => null,
                'paid_on' => $paidOn,
                'payment_reference' => $reference !== '' ? $reference : null,
                'cashier_code' => $code,
                'cashier_cash_movement_id' => $cashMovementId > 0 ? $cashMovementId : null,
                'created_by' => $by->id,
            ]);

            foreach ($this->schedule($amount, $instalments, $firstMonth) as $row) {
                $loan->instalmentRows()->create([
                    'sequence' => $row['sequence'],
                    'due_month' => $row['due_month'],
                    'amount' => $row['amount'],
                    'status' => InstalmentStatus::DUE,
                    'pay_run_id' => null,
                    'note' => null,
                ]);
            }

            return $loan->fresh(['instalmentRows']);
        });
    }

    public function nextLoanNo(int $companyId, int $year): string
    {
        $prefix = 'LN-'.$year.'-';

        $latest = Loan::query()
            ->where('company_id', $companyId)
            ->where('loan_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('loan_no')
            ->value('loan_no');

        $seq = 1;
        if ($latest !== null && preg_match('/^LN-\d{4}-(\d+)$/', $latest, $m) === 1) {
            $seq = (int) $m[1] + 1;
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private function assertFirstMonth(string $firstMonth): void
    {
        $parsed = CarbonImmutable::parse($firstMonth);
        if ($parsed->day !== 1) {
            throw new InvalidLoan('First month must be the first day of a month.');
        }

        $currentMonth = CarbonImmutable::now(config('app.timezone'))->startOfMonth();
        if ($parsed->lt($currentMonth)) {
            throw new InvalidLoan('First month cannot be in the past.');
        }
    }

    private function assertPeriodNotLockedForMonth(string $month): void
    {
        $day = CarbonImmutable::parse($month)->toDateString();
        $frozen = PayRun::query()
            ->whereIn('status', [
                PayRunStatus::APPROVED,
                PayRunStatus::LOCKED,
            ])
            ->whereHas('payPeriod', function ($q) use ($day) {
                $q->whereDate('start_date', '<=', $day)
                    ->whereDate('end_date', '>=', $day);
            })
            ->exists();

        if ($frozen) {
            throw new InvalidLoan('Loans are closed for this period.');
        }
    }

    private function refuseSelf(User $by, Employment $e): void
    {
        if ($by->person_id !== null && (int) $by->person_id === (int) $e->person_id) {
            throw new AuthorizationException('You cannot request a loan for yourself.');
        }
    }

    private function authorizeManage(User $by, int $companyId): void
    {
        if (! $by->can('loan.manage') || ! $this->canAccessCompany($by, $companyId)) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }

    private function authorizePay(User $by, int $companyId): void
    {
        if (! $by->can('advance.pay') || ! $this->canAccessCompany($by, $companyId)) {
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

    private function dateString(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string) $value;
    }
}
