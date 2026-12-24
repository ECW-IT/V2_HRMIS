<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('group_id')->nullable()->after('id');
            $table->string('field', 150)->nullable()->after('employment_id');
            $table->text('old_value')->nullable()->after('field');
            $table->text('new_value')->nullable()->after('old_value');
            $table->string('reason', 255)->nullable()->after('new_value');
            $table->foreignId('approved_by')->nullable()->after('requested_by')->constrained('users')->restrictOnDelete();
            $table->index('group_id');
        });

        DB::table('approval_requests')->whereNull('group_id')->update([
            'group_id' => DB::raw('id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropIndex(['group_id']);
            $table->dropColumn(['group_id', 'field', 'old_value', 'new_value', 'reason', 'approved_by']);
        });
    }
};
