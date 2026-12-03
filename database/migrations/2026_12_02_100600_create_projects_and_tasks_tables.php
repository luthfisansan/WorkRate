<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('department_id');
            $table->string('name', 150);
            $table->string('code', 50);
            $table->text('description')->nullable();
            $table->string('status', 30);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'status']);

            $table->foreign(['company_id', 'department_id'])
                ->references(['company_id', 'id'])
                ->on('departments')
                ->restrictOnDelete();
        });

        Schema::create('project_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('employee_id');
            $table->string('project_role', 30);
            $table->timestamps();

            $table->unique(['company_id', 'project_id', 'employee_id']);

            $table->foreign(['company_id', 'project_id'])
                ->references(['company_id', 'id'])
                ->on('projects')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('created_by');
            $table->string('task_code', 50);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('priority', 20);
            $table->string('status', 30);
            $table->string('complexity', 20);
            $table->decimal('effort_points', 8, 2);
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'task_code']);
            $table->index(['company_id', 'project_id', 'status']);
            $table->index(['company_id', 'status', 'priority']);

            $table->foreign(['company_id', 'project_id'])
                ->references(['company_id', 'id'])
                ->on('projects')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'created_by'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });

        Schema::create('task_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('employee_id');
            $table->decimal('contribution_points', 8, 2)->default(0);
            $table->timestamp('assigned_at');
            $table->timestamps();

            $table->unique(['company_id', 'task_id', 'employee_id']);

            $table->foreign(['company_id', 'task_id'])
                ->references(['company_id', 'id'])
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_effort_points_non_negative CHECK (effort_points >= 0)');
            DB::statement('ALTER TABLE task_assignments ADD CONSTRAINT task_assignments_points_non_negative CHECK (contribution_points >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('task_assignments');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('project_members');
        Schema::dropIfExists('projects');
    }
};
