<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_rates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('compensation_id');

            $table->foreignId('employment_id')->after('company_id')->constrained('employments')->restrictOnDelete();
            $table->foreignId('pay_component_id')->after('employment_id')->constrained('pay_components')->restrictOnDelete();

            $table->index(['employment_id', 'pay_component_id', 'effective_from'], 'pay_rates_emp_comp_from_idx');
        });
    }

    public function down(): void
    {
        Schema::table('pay_rates', function (Blueprint $table) {
            $table->dropIndex('pay_rates_emp_comp_from_idx');
            $table->dropConstrainedForeignId('employment_id');
            $table->dropConstrainedForeignId('pay_component_id');

            $table->foreignId('compensation_id')->after('company_id')->constrained('employee_compensations')->restrictOnDelete();
            $table->index(['compensation_id', 'effective_from']);
        });
    }
};
