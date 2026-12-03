<?php

namespace App\Domain\Reporting\Exports;

use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Dss\Services\SawPeriodService;
use App\Domain\Reporting\Support\ExcelFormulaSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class PeriodRankingsExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithHeadings
{
    public function __construct(
        private readonly AssessmentPeriod $period,
        private readonly ?int $departmentId = null,
        private readonly ?int $positionId = null,
    ) {}

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Peringkat',
            'NIP',
            'Nama Karyawan',
            'Departemen',
            'Jabatan',
            'Status Penilaian',
            'Skor Akhir (SAW)',
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $result = app(SawPeriodService::class)->rankingsForPeriod(
            $this->period,
            $this->departmentId,
            $this->positionId,
        );

        $rows = [];

        foreach ($result['rows'] as $row) {
            $assessment = $row['assessment'];
            $employee = $assessment->employee;

            $rows[] = ExcelFormulaSanitizer::sanitizeRow([
                $row['rank'],
                (string) ($employee?->employee_number ?? '-'),
                (string) ($employee?->name ?? '-'),
                (string) ($employee?->department?->name ?? '-'),
                (string) ($employee?->position?->name ?? '-'),
                $assessment->status->label(),
                round((float) $assessment->final_score, 2),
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
