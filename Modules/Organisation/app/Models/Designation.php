<?php

namespace Modules\Organisation\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CoreHr\Models\Assignment;
use Modules\Organisation\Database\Factories\DesignationFactory;

class Designation extends Model
{
    /** @use HasFactory<DesignationFactory> */
    use Auditable, HasFactory;

    protected $table = 'designations';

    protected $fillable = [
        'code',
        'name',
        'name_key',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    protected static function newFactory(): DesignationFactory
    {
        return DesignationFactory::new();
    }
}
