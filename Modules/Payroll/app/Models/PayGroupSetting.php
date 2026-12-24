<?php

namespace Modules\Payroll\Models;

use App\Support\Audit\Auditable;
use App\Support\Effective\EffectiveDated;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Payroll\Database\Factories\PayGroupSettingFactory;

class PayGroupSetting extends Model
{
    /** @use HasFactory<PayGroupSettingFactory> */
    use Auditable, EffectiveDated, HasFactory;

    protected string $effectiveOwnerKey = 'pay_group_id';

    protected $fillable = [
        'pay_group_id',
        'min_full_days',
        'absence_divisor',
        'extra_day_divisor',
        'extra_day_multiplier',
        'extra_day_epf_liable',
        'bonus_package_limit',
        'late_day_divisor',
        'late_hours_per_day',
        'late_hours_per_month',
        'late_cap_minutes',
        'late_grace_minutes',
        'holiday_work_divisor',
        'ot_hours_divisor',
        'ot_multiplier',
        'ot_grace_minutes',
        'half_day_late_minutes',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'min_full_days' => 'decimal:2',
            'absence_divisor' => 'integer',
            'extra_day_divisor' => 'integer',
            'extra_day_multiplier' => 'decimal:2',
            'extra_day_epf_liable' => 'boolean',
            'bonus_package_limit' => 'decimal:2',
            'late_day_divisor' => 'integer',
            'late_hours_per_day' => 'integer',
            'late_hours_per_month' => 'integer',
            'late_cap_minutes' => 'integer',
            'late_grace_minutes' => 'integer',
            'holiday_work_divisor' => 'integer',
            'ot_hours_divisor' => 'integer',
            'ot_multiplier' => 'decimal:2',
            'ot_grace_minutes' => 'integer',
            'half_day_late_minutes' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function payGroup(): BelongsTo
    {
        return $this->belongsTo(PayGroup::class);
    }

    protected static function newFactory(): PayGroupSettingFactory
    {
        return PayGroupSettingFactory::new();
    }
}
