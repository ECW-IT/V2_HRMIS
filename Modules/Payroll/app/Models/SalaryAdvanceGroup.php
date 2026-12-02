<?php

namespace Modules\Payroll\Models;

use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Calendar\Models\PayPeriod;
use Modules\Payroll\Database\Factories\SalaryAdvanceGroupFactory;
use Modules\Payroll\Enums\AdvanceGroupStatus;
use Modules\Workflow\Models\ApprovalRequest;

class SalaryAdvanceGroup extends Model
{
    /** @use HasFactory<SalaryAdvanceGroupFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $table = 'salary_advance_groups';

    protected $fillable = [
        'company_id',
        'pay_period_id',
        'scheduled_date',
        'name',
        'code',
        'percentage',
        'status',
        'remarks',
        'created_by',
        'approval_request_id',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'percentage' => 'decimal:2',
            'status' => AdvanceGroupStatus::class,
        ];
    }

    public function payPeriod(): BelongsTo
    {
        return $this->belongsTo(PayPeriod::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(SalaryAdvance::class, 'advance_group_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class);
    }

    protected static function newFactory(): SalaryAdvanceGroupFactory
    {
        return SalaryAdvanceGroupFactory::new();
    }
}
