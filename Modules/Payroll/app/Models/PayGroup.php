<?php

namespace Modules\Payroll\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Payroll\Database\Factories\PayGroupFactory;

class PayGroup extends Model
{
    /** @use HasFactory<PayGroupFactory> */
    use Auditable, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function settings(): HasMany
    {
        return $this->hasMany(PayGroupSetting::class);
    }

    protected static function newFactory(): PayGroupFactory
    {
        return PayGroupFactory::new();
    }
}
