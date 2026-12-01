<?php

namespace Modules\Leave\Models;

use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Database\Factories\LeaveApproverFactory;
use Modules\Leave\Enums\LeaveApproverStatus;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;

class LeaveApprover extends Model
{
    /** @use HasFactory<LeaveApproverFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id',
        'employment_id',
        'org_unit_id',
        'approver_employment_id',
        'location_id',
        'status',
        'effective_from',
        'effective_to',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => LeaveApproverStatus::class,
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function approverEmployment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'approver_employment_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** @param  Builder<self>  $query */
    public function scopeEffectiveOn(Builder $query, \DateTimeInterface|string $date): Builder
    {
        $day = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (string) $date;

        return $query
            ->whereDate('effective_from', '<=', $day)
            ->where(function (Builder $q) use ($day) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day);
            });
    }

    protected static function newFactory(): LeaveApproverFactory
    {
        return LeaveApproverFactory::new();
    }
}
