<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 80);
            $table->timestamps();
        });

        Schema::create('pay_group_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_group_id')->constrained('pay_groups')->restrictOnDelete();
            $table->decimal('min_full_days', 6, 2);
            $table->unsignedSmallInteger('absence_divisor');
            $table->unsignedSmallInteger('extra_day_divisor');
            $table->decimal('extra_day_multiplier', 3, 2);
            $table->boolean('extra_day_epf_liable')->default(false);
            $table->decimal('bonus_package_limit', 12, 2)->nullable();
            $table->unsignedSmallInteger('late_day_divisor')->nullable();
            $table->unsignedTinyInteger('late_hours_per_day')->nullable();
            $table->unsignedSmallInteger('late_hours_per_month')->nullable();
            $table->unsignedSmallInteger('late_cap_minutes');
            $table->unsignedSmallInteger('late_grace_minutes')->default(0);
            $table->unsignedSmallInteger('holiday_work_divisor');
            $table->unsignedSmallInteger('ot_hours_divisor');
            $table->decimal('ot_multiplier', 3, 2);
            $table->unsignedSmallInteger('ot_grace_minutes')->default(30);
            $table->unsignedSmallInteger('half_day_late_minutes');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->unique(['pay_group_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_group_settings');
        Schema::dropIfExists('pay_groups');
    }
};
