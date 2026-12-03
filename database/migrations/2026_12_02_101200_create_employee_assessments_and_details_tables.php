<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('period_id');
            $table->decimal('final_score', 8, 4)->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'employee_id', 'period_id']);
            $table->index(['company_id', 'period_id', 'status']);

            $table->foreign(['company_id', 'employee_id'])
                ->references(['company_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();

            $table->foreign(['company_id', 'period_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_periods')
                ->cascadeOnDelete();
        });

        Schema::create('assessment_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('indicator_id');
            $table->decimal('raw_value', 12, 4)->nullable();
            $table->decimal('system_value', 12, 4)->nullable();
            $table->decimal('normalized_score', 8, 4)->nullable();
            $table->decimal('weight_snapshot', 8, 4);
            $table->decimal('final_contribution', 8, 4)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'assessment_id', 'indicator_id']);

            $table->foreign(['company_id', 'assessment_id'])
                ->references(['company_id', 'id'])
                ->on('employee_assessments')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'indicator_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_indicators')
                ->restrictOnDelete();
        });

        Schema::create('assessment_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('detail_id');
            $table->foreignId('evaluator_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('indicator_value_id')->nullable();
            $table->decimal('score_value', 12, 4);
            $table->decimal('system_suggested_value', 12, 4)->nullable();
            $table->text('comment')->nullable();
            $table->text('override_reason')->nullable();
            $table->timestamp('evaluated_at');
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'assessment_id', 'detail_id']);
            $table->index(['company_id', 'evaluator_id']);

            $table->foreign(['company_id', 'assessment_id'])
                ->references(['company_id', 'id'])
                ->on('employee_assessments')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'detail_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_details')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'indicator_value_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_indicator_values')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_evaluations');
        Schema::dropIfExists('assessment_details');
        Schema::dropIfExists('employee_assessments');
    }
};
