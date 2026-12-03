<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Identity\Models\User;
use App\Domain\Reporting\Services\AuditLogger;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AssessmentPeriodService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function create(
        AssessmentTemplate $template,
        string $periodName,
        string $startDate,
        string $endDate,
        AssessmentPeriodStatus $status,
        User $actor,
    ): AssessmentPeriod {
        if ($template->status !== TemplateStatus::Active) {
            throw new DomainException('Periode penilaian hanya dapat dibuat dari template yang berstatus aktif.');
        }

        if ($endDate < $startDate) {
            throw new DomainException('Tanggal selesai periode tidak boleh lebih awal dari tanggal mulai.');
        }

        if ($this->hasOverlappingPeriod($template->id, $startDate, $endDate)) {
            throw new DomainException('Rentang tanggal periode bertumpuk dengan periode yang sudah ada untuk template ini.');
        }

        return DB::transaction(function () use ($template, $periodName, $startDate, $endDate, $status, $actor): AssessmentPeriod {
            $period = AssessmentPeriod::query()->create([
                'template_id' => $template->id,
                'period_name' => trim($periodName),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => $status,
            ]);

            $this->auditLogger->record(
                action: 'assessment_period.created',
                auditable: $period,
                oldValues: null,
                newValues: [
                    'template_id' => $period->template_id,
                    'period_name' => $period->period_name,
                    'start_date' => $period->start_date->toDateString(),
                    'end_date' => $period->end_date->toDateString(),
                    'status' => $period->status->value,
                ],
                userId: $actor->id,
            );

            return $period;
        });
    }

    /**
     * Buat seluruh periode triwulan Q1-Q4 untuk tahun X pada template aktif.
     *
     * @return Collection<int, AssessmentPeriod>
     */
    public function createQuartersForYear(AssessmentTemplate $template, int $year, User $actor): Collection
    {
        if ($template->status !== TemplateStatus::Active) {
            throw new DomainException('Periode triwulan hanya dapat dibuat untuk template yang berstatus aktif.');
        }

        $quarters = $this->quarterlyDefinitions($year);

        return DB::transaction(function () use ($template, $quarters, $year, $actor): Collection {
            $created = new Collection;

            foreach ($quarters as $quarter) {
                if ($this->hasOverlappingPeriod($template->id, $quarter['start_date'], $quarter['end_date'])) {
                    throw new DomainException("Periode {$quarter['period_name']} bertumpuk dengan periode yang sudah terdaftar untuk template ini.");
                }

                $period = AssessmentPeriod::query()->create([
                    'template_id' => $template->id,
                    'period_name' => $quarter['period_name'],
                    'start_date' => $quarter['start_date'],
                    'end_date' => $quarter['end_date'],
                    'status' => AssessmentPeriodStatus::Draft,
                ]);

                $created->push($period);
            }

            $this->auditLogger->record(
                action: 'assessment_period.quarters_generated',
                auditable: $template,
                oldValues: null,
                newValues: [
                    'template_id' => $template->id,
                    'year' => $year,
                    'period_ids' => $created->pluck('id')->all(),
                ],
                userId: $actor->id,
            );

            return $created;
        });
    }

    public function updateStatus(AssessmentPeriod $period, AssessmentPeriodStatus $newStatus, User $actor): AssessmentPeriod
    {
        if ($period->status === AssessmentPeriodStatus::Locked) {
            throw new DomainException('Periode yang sudah dikunci tidak dapat diubah kembali.');
        }

        $oldStatus = $period->status->value;
        $period->update(['status' => $newStatus]);

        $this->auditLogger->record(
            action: 'assessment_period.status_updated',
            auditable: $period,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus->value],
            userId: $actor->id,
        );

        return $period->fresh();
    }

    public function hasOverlappingPeriod(int $templateId, string $startDate, string $endDate, ?int $ignoreId = null): bool
    {
        return AssessmentPeriod::query()
            ->where('template_id', $templateId)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->exists();
    }

    /**
     * @return list<array{quarter: int, period_name: string, start_date: string, end_date: string}>
     */
    public function quarterlyDefinitions(int $year): array
    {
        $quarters = [];

        foreach ([1 => 1, 2 => 4, 3 => 7, 4 => 10] as $quarter => $startMonth) {
            $start = CarbonImmutable::create($year, $startMonth, 1);
            $end = $start->addMonths(2)->endOfMonth();

            $quarters[] = [
                'quarter' => $quarter,
                'period_name' => "Q{$quarter} {$year}",
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ];
        }

        return $quarters;
    }
}
