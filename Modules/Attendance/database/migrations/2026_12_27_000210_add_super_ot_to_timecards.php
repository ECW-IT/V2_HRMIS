<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timecards', function (Blueprint $table) {
            $table->unsignedSmallInteger('super_ot_minutes')->default(0)->after('ot_evening_minutes');
            $table->string('super_ot_status', 16)->nullable()->after('super_ot_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('timecards', function (Blueprint $table) {
            $table->dropColumn(['super_ot_minutes', 'super_ot_status']);
        });
    }
};
