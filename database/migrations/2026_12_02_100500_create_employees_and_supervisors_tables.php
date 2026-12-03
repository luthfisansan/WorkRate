<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('position_id');
            $table->string('employee_number', 50);
            $table->date('join_date');
            $table->string('employment_status', 30);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'employee_number']);
            $table->unique(['company_id', 'user_id']);
            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'employment_status']);

            $table->foreign(['company_id', 'department_id'])
                ->references(['company_id', 'id'])
                ->on('departments')
                ->restrictOnDelete();

            $table->foreign(['company_id', 'position_id'])
                ->references(['company_id', 'id'])
                ->on('positions')
                ->restrictOnDelete();
        });

        Schema::create('employee_supervisors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('supervisor_id');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'employee_id', 'effective_from']);
            $table->index(['company_id', 'supervisor_id', 'effective_from']);

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'supervisor_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE employee_supervisors ADD CONSTRAINT employee_supervisors_no_self CHECK (employee_id <> supervisor_id)');
            DB::statement('ALTER TABLE employee_supervisors ADD CONSTRAINT employee_supervisors_valid_dates CHECK (effective_until IS NULL OR effective_until >= effective_from)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_supervisors');
        Schema::dropIfExists('employees');
    }
};
