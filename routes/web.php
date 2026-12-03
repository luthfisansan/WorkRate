<?php

use App\Domain\Assessment\Http\Controllers\AssessmentApprovalController;
use App\Domain\Assessment\Http\Controllers\AssessmentController;
use App\Domain\Assessment\Http\Controllers\AssessmentEvaluationController;
use App\Domain\Assessment\Http\Controllers\AssessmentEvidenceController;
use App\Domain\Assessment\Http\Controllers\AssessmentPeriodController;
use App\Domain\Assessment\Http\Controllers\AssessmentTemplateController;
use App\Domain\Attendance\Http\Controllers\AttendanceController;
use App\Domain\Attendance\Http\Controllers\LeaveRequestController;
use App\Domain\Attendance\Http\Controllers\OvertimeRequestController;
use App\Domain\Attendance\Http\Controllers\WorkScheduleController;
use App\Domain\Dss\Http\Controllers\DssRankingController;
use App\Domain\Employee\Http\Controllers\EmployeeController;
use App\Domain\Employee\Http\Controllers\EmployeeSupervisorController;
use App\Domain\Identity\Http\Controllers\Auth\ForgotPasswordController;
use App\Domain\Identity\Http\Controllers\Auth\LoginController;
use App\Domain\Identity\Http\Controllers\Auth\ResetPasswordController;
use App\Domain\Identity\Http\Controllers\CompanyMemberController;
use App\Domain\Identity\Http\Controllers\CompanyRoleController;
use App\Domain\Organization\Http\Controllers\CompanySwitchController;
use App\Domain\Organization\Http\Controllers\DepartmentController;
use App\Domain\Organization\Http\Controllers\PlatformImpersonationController;
use App\Domain\Organization\Http\Controllers\PositionController;
use App\Domain\Reporting\Http\Controllers\AuditLogController;
use App\Domain\Reporting\Http\Controllers\DashboardChartController;
use App\Domain\Reporting\Http\Controllers\GeneratedReportController;
use App\Domain\Reporting\Http\Controllers\ReportController;
use App\Domain\Work\Http\Controllers\ProjectController;
use App\Domain\Work\Http\Controllers\ProjectMemberController;
use App\Domain\Work\Http\Controllers\TaskAssignmentController;
use App\Domain\Work\Http\Controllers\TaskAttachmentController;
use App\Domain\Work\Http\Controllers\TaskCommentController;
use App\Domain\Work\Http\Controllers\TaskController;
use App\Domain\Work\Http\Controllers\TaskReviewController;
use App\Domain\Work\Http\Controllers\TaskStatusController;
use App\Domain\Work\Http\Controllers\TaskWorklogController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])
        ->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->name('password.email');

    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])
        ->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/company/select', [CompanySwitchController::class, 'index'])
        ->name('company.select');
    Route::post('/company/switch', [CompanySwitchController::class, 'switch'])
        ->name('company.switch');

    Route::post('/platform/impersonate', [PlatformImpersonationController::class, 'store'])
        ->name('platform.impersonate.store');
    Route::post('/platform/impersonate/exit', [PlatformImpersonationController::class, 'destroy'])
        ->name('platform.impersonate.destroy');
});

Route::middleware(['auth', 'company.context'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('company/members')
        ->name('company.members.')
        ->middleware('permission:users.manage')
        ->group(function (): void {
            Route::get('/', [CompanyMemberController::class, 'index'])->name('index');
            Route::get('/create', [CompanyMemberController::class, 'create'])->name('create');
            Route::post('/', [CompanyMemberController::class, 'store'])->name('store');
            Route::get('/{member}/edit', [CompanyMemberController::class, 'edit'])->name('edit');
            Route::put('/{member}', [CompanyMemberController::class, 'update'])->name('update');
        });

    Route::prefix('company/roles')
        ->name('company.roles.')
        ->middleware('permission:roles.manage')
        ->group(function (): void {
            Route::get('/', [CompanyRoleController::class, 'index'])->name('index');
            Route::get('/create', [CompanyRoleController::class, 'create'])->name('create');
            Route::post('/', [CompanyRoleController::class, 'store'])->name('store');
            Route::get('/{role}/edit', [CompanyRoleController::class, 'edit'])->name('edit');
            Route::put('/{role}', [CompanyRoleController::class, 'update'])->name('update');
            Route::delete('/{role}', [CompanyRoleController::class, 'destroy'])->name('destroy');
        });

    Route::resource('departments', DepartmentController::class)->except(['show']);
    Route::resource('positions', PositionController::class)->except(['show']);
    Route::resource('employees', EmployeeController::class);

    Route::post('employees/{employee}/supervisors', [EmployeeSupervisorController::class, 'store'])
        ->name('employees.supervisors.store');
    Route::delete('employees/{employee}/supervisors/{assignment}', [EmployeeSupervisorController::class, 'destroy'])
        ->name('employees.supervisors.destroy');

    Route::resource('projects', ProjectController::class);
    Route::post('projects/{project}/members', [ProjectMemberController::class, 'store'])
        ->name('projects.members.store');
    Route::delete('projects/{project}/members/{member}', [ProjectMemberController::class, 'destroy'])
        ->name('projects.members.destroy');

    Route::resource('tasks', TaskController::class)->except(['destroy']);
    Route::post('tasks/{task}/assignments', [TaskAssignmentController::class, 'sync'])
        ->name('tasks.assignments.sync');
    Route::post('tasks/{task}/assignments/split-evenly', [TaskAssignmentController::class, 'splitEvenly'])
        ->name('tasks.assignments.split');
    Route::patch('tasks/{task}/status', [TaskStatusController::class, 'update'])
        ->name('tasks.status.update');
    Route::post('tasks/{task}/comments', [TaskCommentController::class, 'store'])
        ->name('tasks.comments.store');
    Route::post('tasks/{task}/worklogs', [TaskWorklogController::class, 'store'])
        ->name('tasks.worklogs.store');
    Route::post('tasks/{task}/reviews', [TaskReviewController::class, 'store'])
        ->name('tasks.reviews.store');
    Route::post('tasks/{task}/attachments', [TaskAttachmentController::class, 'store'])
        ->name('tasks.attachments.store');
    Route::get('tasks/{task}/attachments/{attachment}/download', [TaskAttachmentController::class, 'download'])
        ->name('tasks.attachments.download');

    // Stage 6: Attendance, Work Schedules, Leave, & Overtime
    Route::get('work-schedules', [WorkScheduleController::class, 'index'])
        ->name('work-schedules.index');
    Route::post('work-schedules', [WorkScheduleController::class, 'store'])
        ->name('work-schedules.store');
    Route::put('work-schedules/{work_schedule}', [WorkScheduleController::class, 'update'])
        ->name('work-schedules.update');
    Route::delete('work-schedules/{work_schedule}', [WorkScheduleController::class, 'destroy'])
        ->name('work-schedules.destroy');
    Route::post('work-schedules/assign', [WorkScheduleController::class, 'assign'])
        ->name('work-schedules.assign');
    Route::delete('employee-schedules/{employee_schedule}', [WorkScheduleController::class, 'destroyAssignment'])
        ->name('employee-schedules.destroy');

    Route::get('attendances', [AttendanceController::class, 'index'])
        ->name('attendances.index');
    Route::get('attendances/bulk', [AttendanceController::class, 'bulkCreate'])
        ->name('attendances.bulk.create');
    Route::post('attendances/bulk', [AttendanceController::class, 'bulkStore'])
        ->name('attendances.bulk.store');
    Route::post('attendances/record', [AttendanceController::class, 'record'])
        ->name('attendances.record');
    Route::get('attendances/{attendance}', [AttendanceController::class, 'show'])
        ->name('attendances.show');

    Route::get('leave-requests', [LeaveRequestController::class, 'index'])
        ->name('leave-requests.index');
    Route::post('leave-requests', [LeaveRequestController::class, 'store'])
        ->name('leave-requests.store');
    Route::patch('leave-requests/{leave_request}/decide', [LeaveRequestController::class, 'decide'])
        ->name('leave-requests.decide');

    Route::get('overtime-requests', [OvertimeRequestController::class, 'index'])
        ->name('overtime-requests.index');
    Route::post('overtime-requests', [OvertimeRequestController::class, 'store'])
        ->name('overtime-requests.store');
    Route::patch('overtime-requests/{overtime_request}/decide', [OvertimeRequestController::class, 'decide'])
        ->name('overtime-requests.decide');

    // Stage 7A: Assessment Templates & Quarterly Periods
    Route::resource('assessment-templates', AssessmentTemplateController::class)
        ->except(['show']);
    Route::post('assessment-templates/{assessment_template}/activate', [AssessmentTemplateController::class, 'activate'])
        ->name('assessment-templates.activate');
    Route::post('assessment-templates/{assessment_template}/version', [AssessmentTemplateController::class, 'version'])
        ->name('assessment-templates.version');

    Route::get('assessment-periods', [AssessmentPeriodController::class, 'index'])
        ->name('assessment-periods.index');
    Route::post('assessment-periods', [AssessmentPeriodController::class, 'store'])
        ->name('assessment-periods.store');
    Route::post('assessment-periods/generate-quarters', [AssessmentPeriodController::class, 'generateQuarters'])
        ->name('assessment-periods.generate-quarters');
    Route::patch('assessment-periods/{assessment_period}/status', [AssessmentPeriodController::class, 'updateStatus'])
        ->name('assessment-periods.status.update');

    // Stage 7B: Employee Assessment Workflow, Evaluation, Evidence, Feedback, Approval & Lock
    Route::post('assessment-periods/{assessment_period}/open', [AssessmentController::class, 'openPeriod'])
        ->name('assessment-periods.open');

    Route::get('assessments', [AssessmentController::class, 'index'])
        ->name('assessments.index');
    Route::get('assessments/{assessment}', [AssessmentController::class, 'show'])
        ->name('assessments.show');
    Route::patch('assessments/{assessment}/status', [AssessmentController::class, 'transitionStatus'])
        ->name('assessments.status.transition');
    Route::post('assessments/{assessment}/feedback', [AssessmentController::class, 'submitFeedback'])
        ->name('assessments.feedback.store');

    Route::get('assessments/{assessment}/evaluate', [AssessmentEvaluationController::class, 'edit'])
        ->name('assessments.evaluate.edit');
    Route::post('assessments/{assessment}/calculate', [AssessmentEvaluationController::class, 'calculate'])
        ->name('assessments.evaluate.calculate');
    Route::post('assessments/{assessment}/evaluate', [AssessmentEvaluationController::class, 'store'])
        ->name('assessments.evaluate.store');

    Route::post('assessments/{assessment}/evidences', [AssessmentEvidenceController::class, 'store'])
        ->name('assessments.evidences.store');
    Route::get('assessments/{assessment}/evidences/{evidence}/download', [AssessmentEvidenceController::class, 'download'])
        ->name('assessments.evidences.download');
    Route::delete('assessments/{assessment}/evidences/{evidence}', [AssessmentEvidenceController::class, 'destroy'])
        ->name('assessments.evidences.destroy');

    Route::get('assessments/{assessment}/approve', [AssessmentApprovalController::class, 'show'])
        ->name('assessments.approve.show');
    Route::post('assessments/{assessment}/approve', [AssessmentApprovalController::class, 'decide'])
        ->name('assessments.approve.decide');

    // Stage 8: Decision Support (SAW)
    Route::get('dss/rankings', [DssRankingController::class, 'index'])
        ->middleware('permission:assessments.view_ranking')
        ->name('dss.rankings.index');
    Route::post('dss/periods/{assessment_period}/calculate', [DssRankingController::class, 'calculate'])
        ->middleware('permission:assessments.calculate')
        ->name('dss.periods.calculate');

    // Stage 9: Reporting, Exports & Audit Trail
    Route::get('dashboard/chart-data', DashboardChartController::class)
        ->name('dashboard.chart-data');

    Route::get('reports', [ReportController::class, 'index'])
        ->middleware('permission:reports.view|reports.export')
        ->name('reports.index');
    Route::post('reports/queue', [ReportController::class, 'queue'])
        ->middleware('permission:reports.view|reports.export')
        ->name('reports.queue');
    Route::get('reports/pdf/assessment/{assessment}', [ReportController::class, 'employeeAssessmentPdf'])
        ->middleware('permission:reports.view|reports.export')
        ->name('reports.pdf.assessment');
    Route::get('reports/pdf/period/{period}', [ReportController::class, 'periodRankingsPdf'])
        ->middleware('permission:reports.export')
        ->name('reports.pdf.period');
    Route::get('reports/excel/period/{period}', [ReportController::class, 'periodRankingsExcel'])
        ->middleware('permission:reports.export')
        ->name('reports.excel.period');
    Route::get('reports/excel/attendance', [ReportController::class, 'monthlyAttendanceExcel'])
        ->middleware('permission:reports.export')
        ->name('reports.excel.attendance');
    Route::get('reports/excel/productivity', [ReportController::class, 'taskProductivityExcel'])
        ->middleware('permission:reports.export')
        ->name('reports.excel.productivity');
    Route::get('reports/generated/{generated_report}/status', [GeneratedReportController::class, 'status'])
        ->middleware('permission:reports.view|reports.export')
        ->name('reports.generated.status');
    Route::get('reports/generated/{generated_report}/download', [GeneratedReportController::class, 'download'])
        ->middleware('permission:reports.view|reports.export')
        ->name('reports.generated.download');

    Route::get('audit-logs', [AuditLogController::class, 'index'])
        ->middleware('permission:audit.view')
        ->name('audit-logs.index');
});
