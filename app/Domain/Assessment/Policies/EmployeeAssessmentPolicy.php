<?php

namespace App\Domain\Assessment\Policies;

use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;

class EmployeeAssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('assessments.view_all')
            || $user->can('assessments.view_own')
            || $user->can('assessments.evaluate')
            || $user->can('assessments.approve')
            || $user->can('assessments.lock');
    }

    /**
     * Halaman hasil karyawan / detail penilaian:
     * Karyawan biasa hanya boleh melihat miliknya yang sudah berstatus approved atau locked.
     */
    public function view(User $user, EmployeeAssessment $assessment): bool
    {
        $actorEmployee = $user->employeeInActiveCompany();

        if ($actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id) {
            return $assessment->status->isVisibleToEmployeeResult();
        }

        if ($user->can('assessments.view_all') || $user->can('assessments.approve') || $user->can('assessments.lock')) {
            return true;
        }

        return $this->canActAsEvaluator($user, $assessment);
    }

    public function evaluate(User $user, EmployeeAssessment $assessment): bool
    {
        $actorEmployee = $user->employeeInActiveCompany();

        if ($actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id) {
            return false;
        }

        return $this->canActAsEvaluator($user, $assessment);
    }

    public function approve(User $user, EmployeeAssessment $assessment): bool
    {
        if (! $user->can('assessments.approve')) {
            return false;
        }

        $actorEmployee = $user->employeeInActiveCompany();
        if ($actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id) {
            return false;
        }

        if ($assessment->relationLoaded('evaluations')) {
            return ! $assessment->evaluations->contains(
                static fn ($evaluation): bool => (int) $evaluation->evaluator_id === (int) $user->id,
            );
        }

        return ! $assessment->evaluations()->where('evaluator_id', $user->id)->exists();
    }

    public function lock(User $user, EmployeeAssessment $assessment): bool
    {
        return $user->can('assessments.lock');
    }

    public function submitFeedback(User $user, EmployeeAssessment $assessment): bool
    {
        $actorEmployee = $user->employeeInActiveCompany();

        return $actorEmployee !== null
            && (int) $assessment->employee_id === (int) $actorEmployee->id
            && $assessment->status->allowsFeedback();
    }

    public function uploadEvidence(User $user, EmployeeAssessment $assessment): bool
    {
        if ($this->evaluate($user, $assessment)) {
            return true;
        }

        $actorEmployee = $user->employeeInActiveCompany();

        return $actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id;
    }

    private function canActAsEvaluator(User $user, EmployeeAssessment $assessment): bool
    {
        if ($user->can('assessments.evaluate')) {
            return true;
        }

        $actorEmployee = $user->employeeInActiveCompany();
        if ($actorEmployee === null) {
            return false;
        }

        $assessment->loadMissing('employee', 'period');

        return $assessment->employee->wasSupervisedByDuring(
            supervisorId: $actorEmployee->id,
            startDate: $assessment->period->start_date,
            endDate: $assessment->period->end_date,
        );
    }
}
