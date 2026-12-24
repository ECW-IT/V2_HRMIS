<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timecards', function (Blueprint $table) {
            $table->unsignedSmallInteger('late_approved_minutes')->nullable()->after('late_waived');
            $table->foreignId('late_decided_by')->nullable()->after('late_approved_minutes')->constrained('users')->nullOnDelete();
            $table->dateTime('late_decided_at')->nullable()->after('late_decided_by');
        });
    }

    public function down(): void
    {
        Schema::table('timecards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('late_decided_by');
            $table->dropColumn(['late_approved_minutes', 'late_decided_at']);
        });
    }
};
