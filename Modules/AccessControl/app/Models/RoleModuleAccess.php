<?php

namespace Modules\AccessControl\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AccessControl\Database\Factories\RoleModuleAccessFactory;
use Modules\AccessControl\Enums\PageAccessLevel;
use Spatie\Permission\Models\Role;

class RoleModuleAccess extends Model
{
    /** @use HasFactory<RoleModuleAccessFactory> */
    use Auditable, HasFactory;

    protected $table = 'role_module_access';

    protected $fillable = [
        'role_id',
        'module',
        'level',
    ];

    protected function casts(): array
    {
        return [
            'level' => PageAccessLevel::class,
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    protected static function newFactory(): RoleModuleAccessFactory
    {
        return RoleModuleAccessFactory::new();
    }
}
