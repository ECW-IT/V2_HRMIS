<?php

namespace Modules\Attendance\Models;

use App\Support\Audit\Auditable;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Attendance\Database\Factories\SuperOtAllowanceFactory;

class SuperOtAllowance extends Model
{
    /** @use HasFactory<SuperOtAllowanceFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): SuperOtAllowanceFactory
    {
        return SuperOtAllowanceFactory::new();
    }
}
