<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_rates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employment_id');
            $table->index(['company_id', 'pay_component_id', 'effective_from'], 'pay_rates_company_comp_from_idx');
        });
    }

    public function down(): void
    {
        Schema::table('pay_rates', function (Blueprint $table) {
            $table->dropIndex('pay_rates_company_comp_from_idx');
            $table->foreignId('employment_id')->after('company_id')->constrained('employments')->restrictOnDelete();
            $table->index(['employment_id', 'pay_component_id', 'effective_from'], 'pay_rates_emp_comp_from_idx');
        });
    }
};
