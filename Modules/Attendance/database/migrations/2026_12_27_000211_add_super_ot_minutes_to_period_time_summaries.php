<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('period_time_summaries', function (Blueprint $table) {
            $table->unsignedInteger('super_ot_minutes')->default(0)->after('ot_double_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('period_time_summaries', function (Blueprint $table) {
            $table->dropColumn('super_ot_minutes');
        });
    }
};
