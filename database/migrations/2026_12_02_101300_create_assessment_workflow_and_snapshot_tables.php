<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_evidences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('assessment_id');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('file_path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'assessment_id']);

            $table->foreign(['company_id', 'assessment_id'])
                ->references(['company_id', 'id'])
                ->on('employee_assessments')
                ->cascadeOnDelete();
        });

        Schema::create('assessment_feedbacks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('employee_id');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->text('feedback');
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'assessment_id']);

            $table->foreign(['company_id', 'assessment_id'])
                ->references(['company_id', 'id'])
                ->on('employee_assessments')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });

        Schema::create('assessment_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('assessment_id');
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 20);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'assessment_id']);

            $table->foreign(['company_id', 'assessment_id'])
                ->references(['company_id', 'id'])
                ->on('employee_assessments')
                ->cascadeOnDelete();
        });

        Schema::create('assessment_calculation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('period_id');
            $table->unsignedBigInteger('assessment_id')->nullable();
            $table->foreignId('triggered_by')->constrained('users')->restrictOnDelete();
            $table->string('formula_version', 50);
            $table->jsonb('summary_inputs');
            $table->timestamp('run_at')->useCurrent();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'period_id', 'run_at']);

            $table->foreign(['company_id', 'period_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_periods')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'assessment_id'])
                ->references(['company_id', 'id'])
                ->on('employee_assessments')
                ->cascadeOnDelete();
        });

        Schema::create('assessment_score_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('assessment_id');
            $table->jsonb('snapshot_data');
            $table->foreignId('locked_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('locked_at')->useCurrent();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'assessment_id']);

            $table->foreign(['company_id', 'assessment_id'])
                ->references(['company_id', 'id'])
                ->on('employee_assessments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_score_snapshots');
        Schema::dropIfExists('assessment_calculation_runs');
        Schema::dropIfExists('assessment_approvals');
        Schema::dropIfExists('assessment_feedbacks');
        Schema::dropIfExists('assessment_evidences');
    }
};
