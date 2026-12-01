<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_approvers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('employment_id')->nullable()->constrained('employments')->restrictOnDelete();
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units')->restrictOnDelete();
            $table->foreignId('approver_employment_id')->constrained('employments')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('status', 10);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status', 'effective_from']);
            $table->index(['employment_id', 'effective_from']);
            $table->index(['org_unit_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_approvers');
    }
};
