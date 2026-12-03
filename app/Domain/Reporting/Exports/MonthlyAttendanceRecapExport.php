<?php

namespace App\Domain\Reporting\Exports;

use App\Domain\Attendance\Services\AttendanceSummaryService;
use App\Domain\Employee\Models\Employee;
use App\Domain\Reporting\Support\ExcelFormulaSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class MonthlyAttendanceRecapExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithHeadings
{
    public function __construct(
        private readonly int $year,
        private readonly int $month,
        private readonly ?int $departmentId = null,
    ) {}

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'NIP',
            'Nama Karyawan',
            'Departemen',
            'Jabatan',
            'Hadir Tepat Waktu',
            'Terlambat',
            'Total Hadir',
            'Absen',
            'Cuti / Izin',
            'Hari Libur',
            'Lembur Approved (Menit)',
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $employees = Employee::query()
            ->when($this->departmentId !== null && $this->departmentId > 0, fn ($q) => $q->where('department_id', $this->departmentId))
            ->with(['department:id,name', 'position:id,name'])
            ->orderBy('name')
            ->get();

        $employeeIds = $employees->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $summaries = app(AttendanceSummaryService::class)->forEmployeesInMonth($employeeIds, $this->year, $this->month);

        $rows = [];

        foreach ($employees as $employee) {
            $summary = $summaries[$employee->id] ?? null;

            $rows[] = ExcelFormulaSanitizer::sanitizeRow([
                (string) ($employee->employee_number ?? '-'),
                (string) $employee->name,
                (string) ($employee->department?->name ?? '-'),
                (string) ($employee->position?->name ?? '-'),
                (int) ($summary['present_days'] ?? 0),
                (int) ($summary['late_days'] ?? 0),
                (int) ($summary['attended_days'] ?? 0),
                (int) ($summary['absent_days'] ?? 0),
                (int) ($summary['leave_days'] ?? 0),
                (int) ($summary['holiday_days'] ?? 0),
                (int) ($summary['approved_overtime_minutes'] ?? 0),
            ]);
        }

        return $rows;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
