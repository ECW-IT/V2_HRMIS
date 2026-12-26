<?php

namespace Modules\AccessControl\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AccessControl\Database\Factories\MainRolePageFactory;

class MainRolePage extends Model
{
    /** @use HasFactory<MainRolePageFactory> */
    use Auditable, HasFactory;

    protected $fillable = [
        'main_role_id',
        'page_key',
    ];

    public function mainRole(): BelongsTo
    {
        return $this->belongsTo(MainRole::class);
    }

    protected static function newFactory(): MainRolePageFactory
    {
        return MainRolePageFactory::new();
    }
}
