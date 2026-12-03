<?php

namespace App\Domain\Assessment\Contracts;

use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Employee\Models\Employee;

interface IndicatorCalculator
{
    public function key(): string;

    public function label(): string;

    public function defaultCriterionType(): CriterionType;

    public function unitLabel(): string;

    /**
     * Hitung nilai mentah indikator (presisi 4 desimal) untuk seorang karyawan pada periode penilaian tertentu.
     */
    public function calculate(Employee $employee, AssessmentPeriod $period): string;
}
