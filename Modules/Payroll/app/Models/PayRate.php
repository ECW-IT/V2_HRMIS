<?php

namespace Modules\Payroll\Models;

use App\Support\Audit\Auditable;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Payroll\Database\Factories\PayRateFactory;
use Modules\Payroll\Enums\PayRateStatus;

class PayRate extends Model
{
    /** @use HasFactory<PayRateFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $table = 'pay_rates';

    /** @var list<string> */
    protected array $auditMasked = ['amount'];

    protected $fillable = [
        'company_id',
        'pay_component_id',
        'amount',
        'effective_from',
        'effective_to',
        'status',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'status' => PayRateStatus::class,
        ];
    }

    public function payComponent(): BelongsTo
    {
        return $this->belongsTo(PayComponent::class);
    }

    protected static function newFactory(): PayRateFactory
    {
        return PayRateFactory::new();
    }
}
