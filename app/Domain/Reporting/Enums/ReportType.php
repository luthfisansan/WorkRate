<?php

namespace App\Domain\Reporting\Enums;

enum ReportType: string
{
    case EmployeeAssessmentPdf = 'employee_assessment_pdf';
    case PeriodRankingsPdf = 'period_rankings_pdf';
    case PeriodRankingsExcel = 'period_rankings_excel';
    case MonthlyAttendanceExcel = 'monthly_attendance_excel';
    case TaskProductivityExcel = 'task_productivity_excel';

    public function label(): string
    {
        return match ($this) {
            self::EmployeeAssessmentPdf => 'Rapor Kinerja Karyawan (PDF)',
            self::PeriodRankingsPdf => 'Peringkat Periode (PDF)',
            self::PeriodRankingsExcel => 'Peringkat Periode (Excel)',
            self::MonthlyAttendanceExcel => 'Rekap Absensi Bulanan (Excel)',
            self::TaskProductivityExcel => 'Produktivitas Task Karyawan (Excel)',
        };
    }

    public function isPdf(): bool
    {
        return match ($this) {
            self::EmployeeAssessmentPdf, self::PeriodRankingsPdf => true,
            default => false,
        };
    }

    public function fileExtension(): string
    {
        return $this->isPdf() ? 'pdf' : 'xlsx';
    }

    public function mimeType(): string
    {
        return $this->isPdf()
            ? 'application/pdf'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }
}
