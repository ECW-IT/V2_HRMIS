<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_components', function (Blueprint $table) {
            $table->boolean('in_salary_package')->default(false)->after('taxable');
            $table->boolean('is_fixed_allowance')->default(false)->after('in_salary_package');
        });

        Schema::table('attendance_allowance_tiers', function (Blueprint $table) {
            $table->decimal('deduct_per_absent_day', 12, 2)->default(0)->after('per_day_rate');
            $table->decimal('max_absent_days', 6, 2)->default(3)->after('deduct_per_absent_day');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_allowance_tiers', function (Blueprint $table) {
            $table->dropColumn(['deduct_per_absent_day', 'max_absent_days']);
        });

        Schema::table('pay_components', function (Blueprint $table) {
            $table->dropColumn(['in_salary_package', 'is_fixed_allowance']);
        });
    }
};
