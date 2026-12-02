<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_advance_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('pay_period_id')->constrained('pay_periods')->restrictOnDelete();
            $table->date('scheduled_date');
            $table->string('name', 100);
            $table->string('code', 40);
            $table->decimal('percentage', 5, 2)->nullable();
            $table->string('status', 12);
            $table->string('remarks', 255)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'scheduled_date']);
            $table->unique(['company_id', 'code']);
        });

        Schema::table('salary_advances', function (Blueprint $table) {
            $table->foreignId('advance_group_id')
                ->nullable()
                ->after('pay_period_id')
                ->constrained('salary_advance_groups')
                ->restrictOnDelete();
            $table->string('voucher_no', 100)->nullable()->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('salary_advances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('advance_group_id');
            $table->dropColumn('voucher_no');
        });

        Schema::dropIfExists('salary_advance_groups');
    }
};
