<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('employee_id');
            $table->text('comment');
            $table->timestamps();

            $table->index(['company_id', 'task_id']);

            $table->foreign(['company_id', 'task_id'])
                ->references(['company_id', 'id'])
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });

        Schema::create('task_worklogs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('employee_id');
            $table->integer('duration_minutes');
            $table->date('work_date');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'task_id', 'work_date']);
            $table->index(['company_id', 'employee_id', 'work_date']);

            $table->foreign(['company_id', 'task_id'])
                ->references(['company_id', 'id'])
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });

        Schema::create('task_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('task_id');
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->unsignedBigInteger('changed_by');
            $table->timestamp('changed_at');

            $table->index(['company_id', 'task_id', 'changed_at']);

            $table->foreign(['company_id', 'task_id'])
                ->references(['company_id', 'id'])
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'changed_by'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });

        Schema::create('task_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('reviewer_id');
            $table->string('result', 30);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'task_id']);

            $table->foreign(['company_id', 'task_id'])
                ->references(['company_id', 'id'])
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'reviewer_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });

        Schema::create('task_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('uploaded_by');
            $table->string('file_path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->timestamps();

            $table->index(['company_id', 'task_id']);

            $table->foreign(['company_id', 'task_id'])
                ->references(['company_id', 'id'])
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'uploaded_by'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });

        Schema::create('task_labels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('color', 20);
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'name']);
        });

        Schema::create('task_label_relations', function (Blueprint $table): void {
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('task_label_id');

            $table->primary(['company_id', 'task_id', 'task_label_id']);

            $table->foreign(['company_id', 'task_id'])
                ->references(['company_id', 'id'])
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'task_label_id'])
                ->references(['company_id', 'id'])
                ->on('task_labels')
                ->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE task_worklogs ADD CONSTRAINT task_worklogs_duration_positive CHECK (duration_minutes > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('task_label_relations');
        Schema::dropIfExists('task_labels');
        Schema::dropIfExists('task_attachments');
        Schema::dropIfExists('task_reviews');
        Schema::dropIfExists('task_status_histories');
        Schema::dropIfExists('task_worklogs');
        Schema::dropIfExists('task_comments');
    }
};
