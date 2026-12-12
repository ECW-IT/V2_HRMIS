<?php

namespace Modules\Organisation\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Database\Factories\CompanyFactory;

class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use Auditable, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'address',
        'employee_no_prefix',
        'employee_no_padding',
        'next_employee_seq',
        'next_epf_seq',
        'epf_employer_no',
        'etf_employer_no',
        'tin',
        'is_active',
        'monthly_late_grace_minutes',
    ];

    protected function casts(): array
    {
        return [
            'employee_no_padding' => 'integer',
            'next_employee_seq' => 'integer',
            'next_epf_seq' => 'integer',
            'is_active' => 'boolean',
            'monthly_late_grace_minutes' => 'integer',
        ];
    }

    public function employments(): HasMany
    {
        return $this->hasMany(Employment::class);
    }

    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }
}
