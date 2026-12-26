<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\AccessControl\Database\Seeders\MainRolePermissionSeeder;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('main_roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 80);
            $table->timestamps();
        });

        Schema::create('main_role_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('main_role_id')->constrained('main_roles')->restrictOnDelete();
            $table->string('page_key', 80);
            $table->timestamps();
            $table->unique(['main_role_id', 'page_key']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->foreignId('main_role_id')->nullable()->after('guard_name')->constrained('main_roles')->restrictOnDelete();
        });

        Schema::create('role_module_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->string('module', 30);
            $table->string('level', 20);
            $table->timestamps();
            $table->unique(['role_id', 'module']);
        });

        if (Role::query()->exists()) {
            (new MainRolePermissionSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('role_module_access');

        Schema::table('roles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('main_role_id');
        });

        Schema::dropIfExists('main_role_pages');
        Schema::dropIfExists('main_roles');
    }
};
