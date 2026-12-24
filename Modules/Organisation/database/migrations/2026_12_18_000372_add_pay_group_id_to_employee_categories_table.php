<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_categories', function (Blueprint $table) {
            $table->foreignId('pay_group_id')->nullable()->after('evening_late')->constrained('pay_groups')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pay_group_id');
        });
    }
};
