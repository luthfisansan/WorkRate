<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('leave_type', 30);
            $table->string('approval_status', 20)->default('pending');
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'employee_id', 'approval_status']);
            $table->index(['company_id', 'start_date', 'end_date']);

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_dates_check CHECK (end_date >= start_date)');

        Schema::create('overtime_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->timestamp('start_at');
            $table->timestamp('end_at');
            $table->integer('approved_minutes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'employee_id', 'status']);
            $table->index(['company_id', 'start_at']);

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE overtime_requests ADD CONSTRAINT overtime_requests_range_check CHECK (end_at > start_at)');
        DB::statement('ALTER TABLE overtime_requests ADD CONSTRAINT overtime_requests_approved_minutes_check CHECK (approved_minutes IS NULL OR approved_minutes >= 0)');

        Schema::create('overtime_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('overtime_request_id');
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 20);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'overtime_request_id']);

            $table->foreign(['company_id', 'overtime_request_id'])
                ->references(['company_id', 'id'])
                ->on('overtime_requests')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_approvals');
        Schema::dropIfExists('overtime_requests');
        Schema::dropIfExists('leave_requests');
    }
};
