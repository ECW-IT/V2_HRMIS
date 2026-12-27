<?php

namespace Modules\Payroll\Services;

use App\Support\Effective\EffectiveDating;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exceptions\InvalidCompensation;
use Modules\Payroll\Models\CompanyPaySetting;
use Modules\Payroll\Models\EmployeeCompensation;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Rules\PayRules;

final class CompensationService
{
    /** @var list<CalcMethod> */
    private const ATTACHABLE = [
        CalcMethod::FIXED,
        CalcMethod::PROPORTIONAL,
        CalcMethod::QUANTITY_RATE,
        CalcMethod::NIGHT_UNITS,
    ];

    public function __construct(private readonly PayRuleService $payRules) {}

    /** $data keys: basic_salary, ot_rate_mode, ot_rate?, super_ot_rate?, attendance_tier_code?, change_reason?. */
    public function set(Employment $e, string $from, array $data, ?int $approvalRequestId = null): EmployeeCompensation
    {
        $from = $this->dateString($from);
        $hire = $this->dateString($e->hire_date);

        if ($from < $hire) {
            throw new InvalidCompensation('Compensation effective date is before the hire date.');
        }

        $this->assertPeriodNotLocked($from);

        $existing = EmployeeCompensation::query()->where('employment_id', $e->id)->exists();
        if ($existing && ! $this->isFirstOfMonth($from)) {
            throw new InvalidCompensation('A compensation change must start on the first day of a month.');
        }

        if (! $existing && $from !== $hire && ! $this->isFirstOfMonth($from)) {
            throw new InvalidCompensation('A compensation change must start on the first day of a month.');
        }

        $basic = $this->money($data['basic_salary'] ?? null);
        $type = $e->type instanceof EmploymentType ? $e->type : EmploymentType::from((string) $e->type);

        if (bccomp($basic, '0.00', 2) < 0) {
            throw new InvalidCompensation('Basic salary cannot be negative.');
        }

        if ($type === EmploymentType::INTERN) {
            if (bccomp($basic, '0.00', 2) !== 0) {
                throw new InvalidCompensation('An intern must have a basic salary of zero.');
            }
        } elseif (bccomp($basic, '0.00', 2) <= 0) {
            throw new InvalidCompensation('Basic salary must be greater than zero.');
        }

        $mode = $data['ot_rate_mode'] instanceof OtRateMode
            ? $data['ot_rate_mode']
            : OtRateMode::from((string) ($data['ot_rate_mode'] ?? ''));

        $otRate = null;
        if ($mode === OtRateMode::FIXED) {
            $otRate = $this->money($data['ot_rate'] ?? null);
            if (bccomp($otRate, '0.00', 2) <= 0) {
                throw new InvalidCompensation('A fixed OT rate must be greater than zero.');
            }
        } else {
            $otRate = $this->calculatedOtRate($e, $basic, $from);
        }

        $tierCode = $data['attendance_tier_code'] ?? null;
        if ($tierCode !== null && $tierCode !== '') {
            $tierCode = (string) $tierCode;
            if ($this->payRules->tier($tierCode, $from) === null) {
                throw new InvalidCompensation('Unknown attendance tier.');
            }
        } else {
            $tierCode = null;
        }

        $superOtRate = array_key_exists('super_ot_rate', $data)
            ? $this->optionalMoney($data['super_ot_rate'], 'Super OT rate cannot be negative.')
            : $this->optionalMoney($this->on($e, $from)?->super_ot_rate, 'Super OT rate cannot be negative.');

        $payload = [
            'company_id' => $e->company_id,
            'employment_id' => $e->id,
            'effective_from' => $from,
            'basic_salary' => $basic,
            'ot_rate_mode' => $mode,
            'ot_rate' => $otRate,
            'super_ot_rate' => $superOtRate,
            'attendance_tier_code' => $tierCode,
            'change_reason' => $data['change_reason'] ?? null,
            'approval_request_id' => $approvalRequestId,
        ];

        $sameStart = EmployeeCompensation::query()
            ->where('employment_id', $e->id)
            ->whereDate('effective_from', $from)
            ->first();

        if ($sameStart !== null) {
            $sameStart->fill([
                'basic_salary' => $basic,
                'ot_rate_mode' => $mode,
                'ot_rate' => $otRate,
                'super_ot_rate' => $superOtRate,
                'attendance_tier_code' => $tierCode,
                'change_reason' => $data['change_reason'] ?? null,
                'approval_request_id' => $approvalRequestId,
            ]);
            $sameStart->save();

            return $sameStart->fresh();
        }

        /** @var EmployeeCompensation $saved */
        $saved = EffectiveDating::insert(new EmployeeCompensation($payload));

        return $saved->fresh();
    }

    /** Changes only the attendance tier and keeps the current salary and OT values. */
    public function setAttendanceTier(Employment $e, string $from, mixed $tierCode, ?string $changeReason = null): EmployeeCompensation
    {
        $from = $this->dateString($from);
        $hire = $this->dateString($e->hire_date);

        if ($from < $hire) {
            throw new InvalidCompensation('Compensation effective date is before the hire date.');
        }

        $this->assertPeriodNotLocked($from);

        $existing = EmployeeCompensation::query()->where('employment_id', $e->id)->exists();
        if ($existing && ! $this->isFirstOfMonth($from)) {
            throw new InvalidCompensation('A compensation change must start on the first day of a month.');
        }

        if (! $existing && $from !== $hire && ! $this->isFirstOfMonth($from)) {
            throw new InvalidCompensation('A compensation change must start on the first day of a month.');
        }

        $current = $this->on($e, $from)
            ?? $this->on($e, CarbonImmutable::now(config('app.timezone'))->toDateString());
        if ($current === null) {
            throw new InvalidCompensation('No compensation exists to update.');
        }

        $tierCode = $tierCode !== null && $tierCode !== '' ? (string) $tierCode : null;
        if ($tierCode !== null && $this->payRules->tier($tierCode, $from) === null) {
            throw new InvalidCompensation('Unknown attendance tier.');
        }

        $mode = $current->ot_rate_mode instanceof OtRateMode
            ? $current->ot_rate_mode
            : OtRateMode::from((string) $current->ot_rate_mode);

        $payload = [
            'company_id' => $e->company_id,
            'employment_id' => $e->id,
            'effective_from' => $from,
            'basic_salary' => $this->money($current->basic_salary),
            'ot_rate_mode' => $mode,
            'ot_rate' => $mode === OtRateMode::FIXED
                ? $this->money($current->ot_rate)
                : $this->calculatedOtRate($e, $this->money($current->basic_salary), $from),
            'super_ot_rate' => $this->optionalMoney($current->super_ot_rate, 'Super OT rate cannot be negative.'),
            'attendance_tier_code' => $tierCode,
            'change_reason' => $changeReason,
            'approval_request_id' => null,
        ];

        $sameStart = EmployeeCompensation::query()
            ->where('employment_id', $e->id)
            ->whereDate('effective_from', $from)
            ->first();

        if ($sameStart !== null) {
            $sameStart->fill([
                'basic_salary' => $payload['basic_salary'],
                'ot_rate_mode' => $mode,
                'ot_rate' => $payload['ot_rate'],
                'super_ot_rate' => $payload['super_ot_rate'],
                'attendance_tier_code' => $tierCode,
                'change_reason' => $changeReason,
                'approval_request_id' => null,
            ]);
            $sameStart->save();

            return $sameStart->fresh();
        }

        /** @var EmployeeCompensation $saved */
        $saved = EffectiveDating::insert(new EmployeeCompensation($payload));

        return $saved->fresh();
    }

    public function on(Employment $e, \DateTimeInterface|string $date): ?EmployeeCompensation
    {
        return EmployeeCompensation::query()
            ->where('employment_id', $e->id)
            ->effectiveOn($date)
            ->orderByDesc('effective_from')
            ->first();
    }

    /** OT rate in force: FIXED -> ot_rate; CALCULATED -> round(basic × ot_multiplier ÷ hours_per_month, 2), half-up. */
    public function otRate(EmployeeCompensation $c, PayRules $rules): string
    {
        $mode = $c->ot_rate_mode instanceof OtRateMode
            ? $c->ot_rate_mode
            : OtRateMode::from((string) $c->ot_rate_mode);

        if ($mode === OtRateMode::FIXED) {
            return $this->money($c->ot_rate);
        }

        return $this->rateFromBasic((string) $c->basic_salary, $rules->otMultiplier, $rules->hoursPerMonth);
    }

    /** Calculated OT rate stored on the compensation row: round(basic × ot_multiplier ÷ hours_per_month, 2). */
    public function calculatedOtRate(Employment $e, string $basic, string $on): string
    {
        $settings = CompanyPaySetting::query()
            ->where('company_id', $e->company_id)
            ->effectiveOn($on)
            ->orderByDesc('effective_from')
            ->first();

        if ($settings === null || (int) $settings->hours_per_month <= 0) {
            throw new InvalidCompensation('No pay settings for this company.');
        }

        return $this->rateFromBasic($basic, (string) $settings->ot_multiplier, (int) $settings->hours_per_month);
    }

    private function rateFromBasic(string $basic, string $multiplier, int $hours): string
    {
        $product = bcmul($basic, $multiplier, 6);
        $raw = bcdiv($product, (string) $hours, 6);

        return $this->money(round((float) $raw, 2, PHP_ROUND_HALF_UP));
    }

    public function addComponent(
        Employment $e,
        string $componentCode,
        string $amount,
        string $from,
        ?string $to = null,
        ?string $note = null,
    ): EmployeeComponent {
        $from = $this->dateString($from);
        $to = $to !== null && $to !== '' ? $this->dateString($to) : null;
        $hire = $this->dateString($e->hire_date);

        if ($from < $hire) {
            throw new InvalidCompensation('Component effective date is before the hire date.');
        }

        if ($to !== null && $to < $from) {
            throw new InvalidCompensation('Component end date cannot be before the start date.');
        }

        $this->assertPeriodNotLocked($from);

        $component = PayComponent::query()->where('code', $componentCode)->first();
        if ($component === null || ! $component->is_active) {
            throw new InvalidCompensation('Component is not attachable.');
        }

        $method = $component->method instanceof CalcMethod
            ? $component->method
            : CalcMethod::from((string) $component->method);

        if (! in_array($method, self::ATTACHABLE, true)) {
            throw new InvalidCompensation('Component is not attachable.');
        }

        $amount = $this->money($amount);
        if (bccomp($amount, '0.00', 2) < 0) {
            throw new InvalidCompensation('Component amount cannot be negative.');
        }

        $overlap = EmployeeComponent::query()
            ->where('employment_id', $e->id)
            ->where('pay_component_id', $component->id)
            ->where(function ($q) use ($from, $to) {
                $q->where(function ($inner) use ($from, $to) {
                    $inner->whereDate('effective_from', '<=', $to ?? '9999-12-31')
                        ->where(function ($open) use ($from) {
                            $open->whereNull('effective_to')
                                ->orWhereDate('effective_to', '>=', $from);
                        });
                });
            })
            ->exists();

        if ($overlap) {
            throw new InvalidCompensation($component->name.' is already set for those dates.');
        }

        return EmployeeComponent::query()->create([
            'company_id' => $e->company_id,
            'employment_id' => $e->id,
            'pay_component_id' => $component->id,
            'amount' => $amount,
            'effective_from' => $from,
            'effective_to' => $to,
            'note' => $note,
        ]);
    }

    public function endComponent(EmployeeComponent $c, string $on): EmployeeComponent
    {
        $on = $this->dateString($on);
        $from = $this->dateString($c->effective_from);

        if ($on < $from) {
            throw new InvalidCompensation('Component end date cannot be before the start date.');
        }

        $this->assertPeriodNotLocked($on);

        $c->update(['effective_to' => $on]);

        return $c->fresh();
    }

    /** Ends the open row the day before $from and inserts the same component with a new amount. */
    public function changeComponent(
        EmployeeComponent $c,
        string $from,
        string $amount,
        ?string $note = null,
    ): EmployeeComponent {
        $from = $this->dateString($from);
        $rowFrom = $this->dateString($c->effective_from);

        if ($c->effective_to !== null) {
            throw new InvalidCompensation('Only an open component can be changed.');
        }

        if ($from < $rowFrom) {
            throw new InvalidCompensation('Component change date cannot be before the start date.');
        }

        $this->assertPeriodNotLocked($from);

        $amount = $this->money($amount);
        if (bccomp($amount, '0.00', 2) < 0) {
            throw new InvalidCompensation('Component amount cannot be negative.');
        }

        $code = $c->payComponent?->code;
        if ($code === null) {
            $c->load('payComponent');
            $code = $c->payComponent?->code;
        }
        if ($code === null) {
            throw new InvalidCompensation('Component is not attachable.');
        }

        /** @var Employment $employment */
        $employment = $c->employment ?? Employment::query()->findOrFail($c->employment_id);

        return DB::transaction(function () use ($c, $from, $rowFrom, $amount, $note, $employment) {
            if ($from === $rowFrom) {
                $c->update([
                    'amount' => $amount,
                    'note' => $note ?? $c->note,
                ]);

                return $c->fresh(['payComponent']);
            }

            $endOn = CarbonImmutable::parse($from)->subDay()->toDateString();
            $this->endComponent($c, $endOn);

            $overlap = EmployeeComponent::query()
                ->where('employment_id', $employment->id)
                ->where('pay_component_id', $c->pay_component_id)
                ->where(function ($open) use ($from) {
                    $open->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $from);
                })
                ->exists();

            if ($overlap) {
                throw new InvalidCompensation(($c->payComponent?->name ?? 'Component').' is already set for those dates.');
            }

            return EmployeeComponent::query()->create([
                'company_id' => $employment->company_id,
                'employment_id' => $employment->id,
                'pay_component_id' => $c->pay_component_id,
                'amount' => $amount,
                'effective_from' => $from,
                'effective_to' => null,
                'note' => $note ?? $c->note,
            ]);
        });
    }

    /** Components in force on the date, with their pay component, in display order. */
    public function componentsOn(Employment $e, \DateTimeInterface|string $date): Collection
    {
        $day = $this->dateString($date);

        return EmployeeComponent::query()
            ->with('payComponent')
            ->where('employment_id', $e->id)
            ->whereDate('effective_from', '<=', $day)
            ->where(function ($q) use ($day) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day);
            })
            ->get()
            ->sortBy(fn (EmployeeComponent $row) => $row->payComponent?->display_order ?? PHP_INT_MAX)
            ->values();
    }

    private function assertPeriodNotLocked(string $on): void
    {
        $locked = PayRun::query()
            ->where('status', PayRunStatus::LOCKED)
            ->whereHas('payPeriod', function ($q) use ($on) {
                $q->whereDate('start_date', '<=', $on)
                    ->whereDate('end_date', '>=', $on);
            })
            ->exists();

        if ($locked) {
            throw new InvalidCompensation('Compensation cannot change inside a locked pay period.');
        }
    }

    private function isFirstOfMonth(string $date): bool
    {
        return CarbonImmutable::parse($date)->day === 1;
    }

    private function optionalMoney(mixed $value, string $negativeMessage): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $amount = $this->money($value);
        if (bccomp($amount, '0.00', 2) < 0) {
            throw new InvalidCompensation($negativeMessage);
        }

        return $amount;
    }

    private function money(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }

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
