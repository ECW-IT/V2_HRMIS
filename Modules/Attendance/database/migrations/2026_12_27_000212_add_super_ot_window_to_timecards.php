<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timecards', function (Blueprint $table) {
            $table->dateTime('super_ot_from')->nullable()->after('super_ot_status');
            $table->dateTime('super_ot_to')->nullable()->after('super_ot_from');
        });
    }

    public function down(): void
    {
        Schema::table('timecards', function (Blueprint $table) {
            $table->dropColumn(['super_ot_from', 'super_ot_to']);
        });
    }
};
