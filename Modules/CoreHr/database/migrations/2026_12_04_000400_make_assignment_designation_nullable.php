<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function ($table) {
            $table->dropForeign(['designation_id']);
        });

        DB::statement('ALTER TABLE assignments MODIFY designation_id BIGINT UNSIGNED NULL');

        Schema::table('assignments', function ($table) {
            $table->foreign('designation_id')->references('id')->on('designations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function ($table) {
            $table->dropForeign(['designation_id']);
        });

        DB::statement('ALTER TABLE assignments MODIFY designation_id BIGINT UNSIGNED NOT NULL');

        Schema::table('assignments', function ($table) {
            $table->foreign('designation_id')->references('id')->on('designations')->restrictOnDelete();
        });
    }
};
