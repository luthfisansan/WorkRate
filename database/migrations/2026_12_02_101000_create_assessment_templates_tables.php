<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('position_id');
            $table->string('name', 150);
            $table->integer('version')->default(1);
            $table->decimal('total_weight', 6, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'position_id', 'status']);

            $table->foreign(['company_id', 'position_id'])
                ->references(['company_id', 'id'])
                ->on('positions')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE assessment_templates ADD CONSTRAINT assessment_templates_version_check CHECK (version >= 1)');

        Schema::create('assessment_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('template_id');
            $table->string('name', 120);
            $table->decimal('weight', 6, 2);
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'template_id']);

            $table->foreign(['company_id', 'template_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_templates')
                ->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE assessment_categories ADD CONSTRAINT assessment_categories_weight_check CHECK (weight >= 0 AND weight <= 100)');

        Schema::create('assessment_indicators', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('category_id');
            $table->string('name', 150);
            $table->string('source_type', 20);
            $table->string('calculation_type', 60)->nullable();
            $table->string('criterion_type', 20);
            $table->decimal('weight', 6, 2);
            $table->decimal('minimum_value', 10, 4)->nullable();
            $table->decimal('maximum_value', 10, 4)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'category_id']);

            $table->foreign(['company_id', 'category_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_categories')
                ->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE assessment_indicators ADD CONSTRAINT assessment_indicators_weight_check CHECK (weight >= 0 AND weight <= 100)');
        DB::statement('ALTER TABLE assessment_indicators ADD CONSTRAINT assessment_indicators_min_max_check CHECK (minimum_value IS NULL OR maximum_value IS NULL OR maximum_value >= minimum_value)');

        Schema::create('assessment_indicator_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('indicator_id');
            $table->decimal('score_value', 10, 4);
            $table->string('label', 100);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'indicator_id']);

            $table->foreign(['company_id', 'indicator_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_indicators')
                ->cascadeOnDelete();
        });

        Schema::create('assessment_formula_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('indicator_id');
            $table->string('calculator_key', 80);
            $table->jsonb('config')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'indicator_id']);

            $table->foreign(['company_id', 'indicator_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_indicators')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_formula_configs');
        Schema::dropIfExists('assessment_indicator_values');
        Schema::dropIfExists('assessment_indicators');
        Schema::dropIfExists('assessment_categories');
        Schema::dropIfExists('assessment_templates');
    }
};
