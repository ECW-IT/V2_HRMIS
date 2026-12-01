<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_run_overrides', function (Blueprint $table) {
            $table->string('status', 20)->default('APPROVED')->after('reason');
            $table->foreignId('approval_request_id')
                ->nullable()
                ->after('set_by')
                ->constrained('approval_requests')
                ->restrictOnDelete();
        });

        DB::table('pay_run_overrides')
            ->whereNotNull('cancelled_at')
            ->update(['status' => 'CANCELLED']);
    }

    public function down(): void
    {
        Schema::table('pay_run_overrides', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approval_request_id');
            $table->dropColumn('status');
        });
    }
};
