<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employment_time_profiles', function (Blueprint $table) {
            $table->boolean('evening_late')->nullable()->after('late_deduction');
        });
    }

    public function down(): void
    {
        Schema::table('employment_time_profiles', function (Blueprint $table) {
            $table->dropColumn('evening_late');
        });
    }
};
