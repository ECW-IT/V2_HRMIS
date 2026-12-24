<?php

namespace Modules\Workflow\Models;

use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CoreHr\Models\Employment;
use Modules\Workflow\Database\Factories\ApprovalRequestFactory;
use Modules\Workflow\Enums\ApprovalActionType;
use Modules\Workflow\Enums\ApprovalStatus;

class ApprovalRequest extends Model
{
    /** @use HasFactory<ApprovalRequestFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $fillable = [
        'group_id',
        'approval_definition_id',
        'company_id',
        'employment_id',
        'field',
        'old_value',
        'new_value',
        'reason',
        'subject_type',
        'subject_id',
        'action',
        'payload',
        'status',
        'current_step',
        'requested_by',
        'approved_by',
        'requested_at',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'group_id' => 'integer',
            'action' => ApprovalActionType::class,
            'payload' => 'array',
            'status' => ApprovalStatus::class,
            'current_step' => 'integer',
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(ApprovalDefinition::class, 'approval_definition_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class);
    }

    public function groupId(): int
    {
        return (int) ($this->group_id ?: $this->id);
    }

    public function isCanonical(): bool
    {
        return (int) $this->id === $this->groupId();
    }

    public function canonicalRequest(): self
    {
        if ($this->isCanonical()) {
            return $this;
        }

        return self::query()->findOrFail($this->groupId());
    }

    public function scopeCanonical($query)
    {
        return $query->whereColumn('approval_requests.id', 'approval_requests.group_id');
    }

    protected static function newFactory(): ApprovalRequestFactory
    {
        return ApprovalRequestFactory::new();
    }
}
