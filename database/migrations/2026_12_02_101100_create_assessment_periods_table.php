<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('template_id');
            $table->string('period_name', 100);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'template_id', 'start_date', 'end_date']);
            $table->index(['company_id', 'status']);

            $table->foreign(['company_id', 'template_id'])
                ->references(['company_id', 'id'])
                ->on('assessment_templates')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE assessment_periods ADD CONSTRAINT assessment_periods_dates_check CHECK (end_date >= start_date)');
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_periods');
    }
};
