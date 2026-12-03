<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 100);
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('late_tolerance_minutes')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'name']);
        });

        DB::statement('ALTER TABLE work_schedules ADD CONSTRAINT work_schedules_tolerance_non_negative CHECK (late_tolerance_minutes >= 0)');

        Schema::create('employee_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('work_schedule_id');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'employee_id', 'effective_from']);

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'work_schedule_id'])
                ->references(['company_id', 'id'])
                ->on('work_schedules')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE employee_schedules ADD CONSTRAINT employee_schedules_dates_check CHECK (effective_until IS NULL OR effective_until >= effective_from)');

        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->date('attendance_date');
            $table->timestamp('check_in')->nullable();
            $table->timestamp('check_out')->nullable();
            $table->string('status', 20);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'employee_id', 'attendance_date']);
            $table->index(['company_id', 'attendance_date', 'status']);

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE attendances ADD CONSTRAINT attendances_checkout_after_checkin CHECK (check_out IS NULL OR check_in IS NULL OR check_out > check_in)');

        Schema::create('attendance_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('attendance_id');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->jsonb('old_values');
            $table->jsonb('new_values');
            $table->text('reason');
            $table->timestamp('changed_at')->useCurrent();

            $table->index(['company_id', 'attendance_id', 'changed_at']);

            $table->foreign(['company_id', 'attendance_id'])
                ->references(['company_id', 'id'])
                ->on('attendances')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_audits');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('employee_schedules');
        Schema::dropIfExists('work_schedules');
    }
};
