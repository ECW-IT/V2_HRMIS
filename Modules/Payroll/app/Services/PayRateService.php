<?php

namespace Modules\Payroll\Services;

use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\PayRateStatus;
use Modules\Payroll\Exceptions\InvalidPayRate;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRate;

final class PayRateService
{
    /** @var list<CalcMethod> */
    private const ATTACHABLE = [
        CalcMethod::FIXED,
        CalcMethod::PROPORTIONAL,
        CalcMethod::QUANTITY_RATE,
        CalcMethod::NIGHT_UNITS,
    ];

    /**
     * Employment flags that pull a company pay rate into payroll when set.
     *
     * @var array<string, string> component code => employment boolean attribute
     */
    public const FLAG_CODES = [
        'HOSTEL' => 'hostel_available',
        'BREAKFAST' => 'food_breakfast',
        'LUNCH' => 'food_lunch',
        'DINNER' => 'food_dinner',
    ];

    /**
     * @param  array{pay_component_id: int, amount: string|float|int, effective_from: string, effective_to?: string|null, status?: string, remark?: string|null, company_id?: int}  $data
     */
    public function create(array $data): PayRate
    {
        Gate::authorize('compensation.manage');

        $companyId = (int) ($data['company_id'] ?? CompanyContext::id() ?? 0);
        if ($companyId <= 0) {
            throw new InvalidPayRate('Select a company first.');
        }

        $component = PayComponent::query()->find((int) $data['pay_component_id']);
        if ($component === null || ! $component->is_active) {
            throw new InvalidPayRate('Select a valid pay component.');
        }

        $method = $component->method instanceof CalcMethod
            ? $component->method
            : CalcMethod::from((string) $component->method);

        if (! in_array($method, self::ATTACHABLE, true)) {
            throw new InvalidPayRate('That pay component cannot be attached as a rate.');
        }

        $amount = $this->normalizeAmount($data['amount'] ?? null);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidPayRate('Amount must be greater than zero.');
        }

        $from = trim((string) ($data['effective_from'] ?? ''));
        if ($from === '') {
            throw new InvalidPayRate('Enter an effective from date.');
        }

        $to = isset($data['effective_to']) && $data['effective_to'] !== '' && $data['effective_to'] !== null
            ? trim((string) $data['effective_to'])
            : null;

        if ($to !== null && $to < $from) {
            throw new InvalidPayRate('effective_to cannot be before effective_from.');
        }

        $status = $this->normalizeStatus($data['status'] ?? PayRateStatus::ACTIVE->value);
        $remark = $this->normalizeRemark($data['remark'] ?? null);

        return DB::transaction(function () use ($companyId, $component, $amount, $from, $to, $status, $remark) {
            $this->closeOpenRate($companyId, $component->id, $from);

            return PayRate::query()->create([
                'company_id' => $companyId,
                'pay_component_id' => $component->id,
                'amount' => $amount,
                'effective_from' => $from,
                'effective_to' => $to,
                'status' => $status,
                'remark' => $remark,
            ])->fresh(['payComponent']);
        });
    }

    /**
     * @param  array{amount?: string|float|int, effective_to?: string|null, status?: string, remark?: string|null}  $data
     */
    public function update(PayRate $rate, array $data): PayRate
    {
        Gate::authorize('compensation.manage');

        return DB::transaction(function () use ($rate, $data) {
            if (array_key_exists('amount', $data)) {
                $amount = $this->normalizeAmount($data['amount']);
                if (bccomp($amount, '0.00', 2) <= 0) {
                    throw new InvalidPayRate('Amount must be greater than zero.');
                }
                $rate->amount = $amount;
            }

            if (array_key_exists('effective_to', $data)) {
                $to = $data['effective_to'] !== '' && $data['effective_to'] !== null
                    ? trim((string) $data['effective_to'])
                    : null;
                if ($to !== null && $to < $rate->effective_from->toDateString()) {
                    throw new InvalidPayRate('effective_to cannot be before effective_from.');
                }
                $rate->effective_to = $to;
            }

            if (array_key_exists('status', $data)) {
                $rate->status = $this->normalizeStatus((string) $data['status']);
            }

            if (array_key_exists('remark', $data)) {
                $rate->remark = $this->normalizeRemark($data['remark']);
            }

            $rate->save();

            return $rate->fresh(['payComponent']);
        });
    }

    public function deactivate(PayRate $rate): PayRate
    {
        Gate::authorize('compensation.manage');

        $rate->status = PayRateStatus::INACTIVE;
        if ($rate->effective_to === null) {
            $rate->effective_to = now(config('app.timezone'))->toDateString();
        }
        $rate->save();

        return $rate->fresh(['payComponent']);
    }

    /** Current ACTIVE company rate for a component code on a date, or null. */
    public function currentFor(int $companyId, string $componentCode, \DateTimeInterface|string $on): ?PayRate
    {
        $day = $on instanceof \DateTimeInterface ? $on->format('Y-m-d') : (string) $on;

        return PayRate::query()
            ->with('payComponent')
            ->where('company_id', $companyId)
            ->where('status', PayRateStatus::ACTIVE)
            ->whereDate('effective_from', '<=', $day)
            ->where(function ($q) use ($day) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day);
            })
            ->whereHas('payComponent', fn ($q) => $q->where('code', $componentCode))
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Current ACTIVE amounts keyed by component code (latest effective_from wins per code).
     *
     * @param  list<string>  $componentCodes
     * @return array<string, string> code => amount
     */
    public function currentAmountsFor(int $companyId, array $componentCodes, \DateTimeInterface|string $on): array
    {
        $codes = array_values(array_unique(array_filter(array_map('strval', $componentCodes))));
        if ($codes === []) {
            return [];
        }

        $day = $on instanceof \DateTimeInterface ? $on->format('Y-m-d') : (string) $on;

        $rates = PayRate::query()
            ->with('payComponent:id,code')
            ->where('company_id', $companyId)
            ->where('status', PayRateStatus::ACTIVE)
            ->whereDate('effective_from', '<=', $day)
            ->where(function ($q) use ($day) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day);
            })
            ->whereHas('payComponent', fn ($q) => $q->whereIn('code', $codes))
            ->orderByDesc('effective_from')
            ->get(['id', 'pay_component_id', 'amount', 'effective_from']);

        $amounts = [];
        foreach ($rates as $rate) {
            $code = (string) ($rate->payComponent?->code ?? '');
            if ($code === '' || array_key_exists($code, $amounts)) {
                continue;
            }
            $amounts[$code] = (string) $rate->amount;
        }

        return $amounts;
    }

    /**
     * Sum current BREAKFAST / LUNCH / DINNER rates for the ticked meal flags.
     */
    public function mealsTotalForFlags(
        int $companyId,
        bool $breakfast,
        bool $lunch,
        bool $dinner,
        \DateTimeInterface|string $on,
    ): string {
        $codes = [];
        if ($breakfast) {
            $codes[] = 'BREAKFAST';
        }
        if ($lunch) {
            $codes[] = 'LUNCH';
        }
        if ($dinner) {
            $codes[] = 'DINNER';
        }
        if ($codes === []) {
            return '0.00';
        }

        $total = '0.00';
        foreach ($this->currentAmountsFor($companyId, $codes, $on) as $amount) {
            $total = bcadd($total, $this->moneyAmount($amount), 2);
        }

        return $total;
    }

    public function anyMealFlagOn(bool $breakfast, bool $lunch, bool $dinner): bool
    {
        return $breakfast || $lunch || $dinner;
    }

    private function moneyAmount(string $amount): string
    {
        $raw = str_replace(',', '', trim($amount));
        if ($raw === '' || ! is_numeric($raw)) {
            return '0.00';
        }

        return bcadd($raw, '0', 2);
    }

    private function closeOpenRate(int $companyId, int $payComponentId, string $from): void
    {
        $open = PayRate::query()
            ->where('company_id', $companyId)
            ->where('pay_component_id', $payComponentId)
            ->whereNull('effective_to')
            ->where('status', PayRateStatus::ACTIVE)
            ->orderByDesc('effective_from')
            ->first();

        if ($open === null) {
            $overlap = PayRate::query()
                ->where('company_id', $companyId)
                ->where('pay_component_id', $payComponentId)
                ->whereDate('effective_from', '<=', $from)
                ->where(function ($q) use ($from) {
                    $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from);
                })
                ->exists();

            if ($overlap) {
                throw new InvalidPayRate('A pay rate already covers those dates for this component.');
            }

            return;
        }

        $openFrom = $open->effective_from->toDateString();
        if ($from < $openFrom) {
            throw new InvalidPayRate('Effective from cannot be before the open rate start date.');
        }

        if ($from === $openFrom) {
            throw new InvalidPayRate('A pay rate already starts on this date for this component.');
        }

        $open->effective_to = CarbonImmutable::parse($from)->subDay()->toDateString();
        $open->save();
    }

    private function normalizeAmount(mixed $amount): string
    {
        if ($amount === null || $amount === '') {
            throw new InvalidPayRate('Enter an amount.');
        }

        $raw = is_string($amount) ? str_replace(',', '', trim($amount)) : (string) $amount;
        if (! is_numeric($raw) || (float) $raw < 0) {
            throw new InvalidPayRate('Enter a valid amount.');
        }

        return number_format((float) $raw, 2, '.', '');
    }

    private function normalizeStatus(string $status): PayRateStatus
    {
        $status = strtoupper(trim($status));
        $enum = PayRateStatus::tryFrom($status);
        if ($enum === null) {
            throw new InvalidPayRate('Status must be ACTIVE or INACTIVE.');
        }

        return $enum;
    }

    private function normalizeRemark(mixed $remark): ?string
    {
        if ($remark === null) {
            return null;
        }

        $remark = trim((string) $remark);

        return $remark === '' ? null : mb_substr($remark, 0, 255);
    }
}
