<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_advances', function (Blueprint $table) {
            $table->decimal('approved_amount', 12, 2)->nullable()->after('amount');
        });

        Schema::table('salary_advance_groups', function (Blueprint $table) {
            $table->foreignId('approval_request_id')
                ->nullable()
                ->after('created_by')
                ->constrained('approval_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('salary_advance_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approval_request_id');
        });

        Schema::table('salary_advances', function (Blueprint $table) {
            $table->dropColumn('approved_amount');
        });
    }
};
