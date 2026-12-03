<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employments', function (Blueprint $table) {
            $table->date('attendance_inactive_from')->nullable()->after('attendance_active');
        });

        DB::table('employments')
            ->where('attendance_active', false)
            ->whereNull('attendance_inactive_from')
            ->update(['attendance_inactive_from' => DB::raw('hire_date')]);
    }

    public function down(): void
    {
        Schema::table('employments', function (Blueprint $table) {
            $table->dropColumn('attendance_inactive_from');
        });
    }
};
