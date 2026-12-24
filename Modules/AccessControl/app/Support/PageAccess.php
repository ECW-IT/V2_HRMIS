<?php

namespace Modules\AccessControl\Support;

final class PageAccess
{
    /** @param  list<string>  $permissions */
    public static function canAny(array $permissions): bool
    {
        return auth()->user()?->canAny($permissions) ?? false;
    }

    /** @param  list<string>  $permissions */
    public static function authorizeAny(array $permissions): void
    {
        abort_unless(self::canAny($permissions), 403);
    }
}
