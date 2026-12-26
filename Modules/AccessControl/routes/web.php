<?php

use Illuminate\Support\Facades\Route;
use Modules\AccessControl\Livewire\Audit\AuditLogList;
use Modules\AccessControl\Livewire\Permissions\MainRolePermissions;
use Modules\AccessControl\Livewire\Permissions\PermissionPageList;
use Modules\AccessControl\Livewire\Permissions\SubRolePermissions;
use Modules\AccessControl\Livewire\Roles\RoleList;
use Modules\AccessControl\Livewire\Roles\RolePermissions;
use Modules\AccessControl\Livewire\Users\UserList;

Route::middleware(['auth', 'password.changed', 'can:access-control.view'])
    ->prefix('access-control')
    ->name('access-control.')
    ->group(function () {
        Route::get('/users', UserList::class)->name('users.index');
        Route::get('/roles', RoleList::class)->name('roles.index');
        Route::get('/roles/{role}/permissions', RolePermissions::class)->name('roles.permissions');
        Route::get('/permissions', PermissionPageList::class)->name('permissions.index');
        Route::get('/permissions/main/{mainRole}', MainRolePermissions::class)->name('permissions.main');
        Route::get('/permissions/main/{mainRole}/roles/{role}', SubRolePermissions::class)->name('permissions.sub');
    });

Route::middleware(['auth', 'password.changed', 'can:audit.view'])
    ->prefix('access-control')
    ->name('access-control.')
    ->group(function () {
        Route::get('/audit', AuditLogList::class)->name('audit.index');
    });
