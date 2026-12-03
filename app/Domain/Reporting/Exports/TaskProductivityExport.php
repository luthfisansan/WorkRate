<?php

namespace App\Domain\Reporting\Exports;

use App\Domain\Employee\Models\Employee;
use App\Domain\Reporting\Support\ExcelFormulaSanitizer;
use App\Domain\Work\Services\WorkSummaryService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class TaskProductivityExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithHeadings
{
    public function __construct(
        private readonly string $startDate,
        private readonly string $endDate,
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
            'Task Selesai',
            'Task Tepat Waktu',
            'Ketepatan Waktu (%)',
            'Total Poin Kontribusi',
            'Review Disetujui',
            'Rework / Revisi',
            'Persentase Rework (%)',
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

        $workSummaryService = app(WorkSummaryService::class);
        $employeeIds = $employees->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $summaries = $workSummaryService->forEmployeesInRange($employeeIds, $this->startDate, $this->endDate);
        $rows = [];

        foreach ($employees as $employee) {
            $summary = $summaries[$employee->id] ?? null;

            $rows[] = ExcelFormulaSanitizer::sanitizeRow([
                (string) ($employee->employee_number ?? '-'),
                (string) $employee->name,
                (string) ($employee->department?->name ?? '-'),
                (string) ($employee->position?->name ?? '-'),
                (int) ($summary['completed_tasks_count'] ?? 0),
                (int) ($summary['on_time_tasks_count'] ?? 0),
                round((float) ($summary['on_time_rate'] ?? 0), 2),
                round((float) ($summary['completed_contribution_points'] ?? 0), 2),
                (int) ($summary['approved_reviews_count'] ?? 0),
                (int) ($summary['rework_reviews_count'] ?? 0),
                round((float) ($summary['rework_rate'] ?? 0), 2),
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
