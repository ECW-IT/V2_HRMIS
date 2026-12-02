<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_advances', function (Blueprint $table) {
            $table->string('cashier_code', 100)->nullable()->after('payment_reference');
            $table->unsignedBigInteger('cashier_cash_movement_id')->nullable()->after('cashier_code');
            $table->index('cashier_code');
            $table->index('cashier_cash_movement_id');
        });
    }

    public function down(): void
    {
        Schema::table('salary_advances', function (Blueprint $table) {
            $table->dropIndex(['cashier_code']);
            $table->dropIndex(['cashier_cash_movement_id']);
            $table->dropColumn(['cashier_code', 'cashier_cash_movement_id']);
        });
    }
};
