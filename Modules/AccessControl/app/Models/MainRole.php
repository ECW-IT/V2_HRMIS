<?php

namespace Modules\AccessControl\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\AccessControl\Database\Factories\MainRoleFactory;
use Spatie\Permission\Models\Role;

class MainRole extends Model
{
    /** @use HasFactory<MainRoleFactory> */
    use Auditable, HasFactory;

    protected $fillable = [
        'code',
        'name',
    ];

    public function pages(): HasMany
    {
        return $this->hasMany(MainRolePage::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class, 'main_role_id');
    }

    protected static function newFactory(): MainRoleFactory
    {
        return MainRoleFactory::new();
    }
}
