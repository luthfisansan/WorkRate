<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentFormulaConfig;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentIndicatorValue;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Identity\Models\User;
use App\Domain\Reporting\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class AssessmentTemplateService
{
    public function __construct(
        private readonly AssessmentTemplateValidator $validator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{position_id: int, name: string, status: string, categories: list<array<string, mixed>>}  $data
     */
    public function create(array $data, User $actor): AssessmentTemplate
    {
        $status = TemplateStatus::from($data['status']);
        $validation = $this->validator->validateStructure($data['categories'], $status);

        if ($validation['errors'] !== []) {
            throw new DomainException(reset($validation['errors']));
        }

        return DB::transaction(function () use ($data, $status, $validation, $actor): AssessmentTemplate {
            $template = AssessmentTemplate::query()->create([
                'position_id' => (int) $data['position_id'],
                'name' => trim($data['name']),
                'version' => 1,
                'total_weight' => $validation['total_weight'],
                'status' => $status,
            ]);

            $this->syncStructure($template, $data['categories']);

            $fresh = $template->fresh(['position', 'categories.indicators.scaleValues', 'categories.indicators.formulaConfig']);

            $this->auditLogger->record(
                action: 'assessment_template.created',
                auditable: $fresh,
                oldValues: null,
                newValues: $this->snapshot($fresh),
                userId: $actor->id,
            );

            return $fresh;
        });
    }

    /**
     * Perbarui template. Jika sudah dipakai oleh periode, tidak memutasi versi lama melainkan membuat versi baru (version + 1).
     *
     * @param  array{position_id: int, name: string, status: string, categories: list<array<string, mixed>>}  $data
     * @return array{template: AssessmentTemplate, forked: bool}
     */
    public function update(AssessmentTemplate $template, array $data, User $actor): array
    {
        $status = TemplateStatus::from($data['status']);
        $validation = $this->validator->validateStructure($data['categories'], $status);

        if ($validation['errors'] !== []) {
            throw new DomainException(reset($validation['errors']));
        }

        return DB::transaction(function () use ($template, $data, $status, $validation, $actor): array {
            if ($template->isUsedInPeriod()) {
                $nextVersion = $this->nextVersionFor($template, trim($data['name']), (int) $data['position_id']);

                $newVersion = AssessmentTemplate::query()->create([
                    'position_id' => (int) $data['position_id'],
                    'name' => trim($data['name']),
                    'version' => $nextVersion,
                    'total_weight' => $validation['total_weight'],
                    'status' => $status,
                ]);

                $this->syncStructure($newVersion, $data['categories']);

                $fresh = $newVersion->fresh(['position', 'categories.indicators.scaleValues', 'categories.indicators.formulaConfig']);

                $this->auditLogger->record(
                    action: 'assessment_template.version_created',
                    auditable: $fresh,
                    oldValues: [
                        'source_template_id' => $template->id,
                        'source_version' => $template->version,
                    ],
                    newValues: $this->snapshot($fresh),
                    userId: $actor->id,
                );

                return ['template' => $fresh, 'forked' => true];
            }

            $template->load(['categories.indicators.scaleValues', 'categories.indicators.formulaConfig']);
            $oldSnapshot = $this->snapshot($template);

            $template->update([
                'position_id' => (int) $data['position_id'],
                'name' => trim($data['name']),
                'total_weight' => $validation['total_weight'],
                'status' => $status,
            ]);

            $template->categories()->delete();
            $this->syncStructure($template, $data['categories']);

            $fresh = $template->fresh(['position', 'categories.indicators.scaleValues', 'categories.indicators.formulaConfig']);

            $this->auditLogger->record(
                action: 'assessment_template.updated',
                auditable: $fresh,
                oldValues: $oldSnapshot,
                newValues: $this->snapshot($fresh),
                userId: $actor->id,
            );

            return ['template' => $fresh, 'forked' => false];
        });
    }

    public function activate(AssessmentTemplate $template, User $actor): AssessmentTemplate
    {
        if ($template->isUsedInPeriod()) {
            throw new DomainException('Template yang sudah dipakai periode tidak dapat diubah statusnya; buat versi baru terlebih dahulu.');
        }

        $this->validator->assertTemplateActivatable($template);

        $oldStatus = $template->status->value;
        $totalWeight = $this->validator->normalizeDecimal(
            $template->categories()->sum('weight'),
            2,
        );

        $template->update([
            'status' => TemplateStatus::Active,
            'total_weight' => $totalWeight,
        ]);

        $this->auditLogger->record(
            action: 'assessment_template.activated',
            auditable: $template,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => TemplateStatus::Active->value, 'total_weight' => $totalWeight],
            userId: $actor->id,
        );

        return $template->fresh();
    }

    public function createVersionCopy(AssessmentTemplate $template, User $actor): AssessmentTemplate
    {
        $template->loadMissing('categories.indicators.scaleValues', 'categories.indicators.formulaConfig');

        return DB::transaction(function () use ($template, $actor): AssessmentTemplate {
            $nextVersion = $this->nextVersionFor($template, $template->name, (int) $template->position_id);

            $copy = AssessmentTemplate::query()->create([
                'position_id' => $template->position_id,
                'name' => $template->name,
                'version' => $nextVersion,
                'total_weight' => $template->total_weight,
                'status' => TemplateStatus::Draft,
            ]);

            foreach ($template->categories as $category) {
                $newCategory = AssessmentCategory::query()->create([
                    'template_id' => $copy->id,
                    'name' => $category->name,
                    'weight' => $category->weight,
                ]);

                foreach ($category->indicators as $indicator) {
                    $newIndicator = AssessmentIndicator::query()->create([
                        'category_id' => $newCategory->id,
                        'name' => $indicator->name,
                        'source_type' => $indicator->source_type,
                        'calculation_type' => $indicator->calculation_type,
                        'criterion_type' => $indicator->criterion_type,
                        'weight' => $indicator->weight,
                        'minimum_value' => $indicator->minimum_value,
                        'maximum_value' => $indicator->maximum_value,
                    ]);

                    foreach ($indicator->scaleValues as $scaleValue) {
                        AssessmentIndicatorValue::query()->create([
                            'indicator_id' => $newIndicator->id,
                            'score_value' => $scaleValue->score_value,
                            'label' => $scaleValue->label,
                            'description' => $scaleValue->description,
                        ]);
                    }

                    if ($indicator->formulaConfig !== null) {
                        AssessmentFormulaConfig::query()->create([
                            'indicator_id' => $newIndicator->id,
                            'calculator_key' => $indicator->formulaConfig->calculator_key,
                            'config' => $indicator->formulaConfig->config,
                        ]);
                    }
                }
            }

            $fresh = $copy->fresh(['position', 'categories.indicators.scaleValues', 'categories.indicators.formulaConfig']);

            $this->auditLogger->record(
                action: 'assessment_template.version_created',
                auditable: $fresh,
                oldValues: [
                    'source_template_id' => $template->id,
                    'source_version' => $template->version,
                ],
                newValues: $this->snapshot($fresh),
                userId: $actor->id,
            );

            return $fresh;
        });
    }

    public function delete(AssessmentTemplate $template, User $actor): void
    {
        if ($template->isUsedInPeriod()) {
            throw new DomainException('Template yang sudah dipakai periode penilaian tidak dapat dihapus.');
        }

        $snapshot = $this->snapshot($template);
        $template->delete();

        $this->auditLogger->record(
            action: 'assessment_template.deleted',
            auditable: $template,
            oldValues: $snapshot,
            newValues: null,
            userId: $actor->id,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $categories
     */
    private function syncStructure(AssessmentTemplate $template, array $categories): void
    {
        foreach ($categories as $categoryData) {
            $category = AssessmentCategory::query()->create([
                'template_id' => $template->id,
                'name' => trim((string) $categoryData['name']),
                'weight' => $this->validator->normalizeDecimal($categoryData['weight'], 2),
            ]);

            $indicators = is_array($categoryData['indicators'] ?? null) ? $categoryData['indicators'] : [];

            foreach ($indicators as $indicatorData) {
                $sourceType = IndicatorSourceType::from((string) $indicatorData['source_type']);
                $criterionType = CriterionType::from((string) $indicatorData['criterion_type']);
                $calculatorKey = in_array($sourceType, [IndicatorSourceType::Automatic, IndicatorSourceType::Hybrid], true)
                    ? trim((string) ($indicatorData['calculator_key'] ?? ''))
                    : null;

                $minVal = isset($indicatorData['minimum_value']) && $indicatorData['minimum_value'] !== '' && $indicatorData['minimum_value'] !== null
                    ? $this->validator->normalizeDecimal($indicatorData['minimum_value'], 4)
                    : null;
                $maxVal = isset($indicatorData['maximum_value']) && $indicatorData['maximum_value'] !== '' && $indicatorData['maximum_value'] !== null
                    ? $this->validator->normalizeDecimal($indicatorData['maximum_value'], 4)
                    : null;

                $indicator = AssessmentIndicator::query()->create([
                    'category_id' => $category->id,
                    'name' => trim((string) $indicatorData['name']),
                    'source_type' => $sourceType,
                    'calculation_type' => $calculatorKey !== '' ? $calculatorKey : null,
                    'criterion_type' => $criterionType,
                    'weight' => $this->validator->normalizeDecimal($indicatorData['weight'], 2),
                    'minimum_value' => $minVal,
                    'maximum_value' => $maxVal,
                ]);

                if ($calculatorKey !== null && $calculatorKey !== '') {
                    AssessmentFormulaConfig::query()->create([
                        'indicator_id' => $indicator->id,
                        'calculator_key' => $calculatorKey,
                        'config' => is_array($indicatorData['formula_config'] ?? null) ? $indicatorData['formula_config'] : null,
                    ]);
                }

                if ($sourceType === IndicatorSourceType::Manual) {
                    $scaleValues = is_array($indicatorData['scale_values'] ?? null) ? $indicatorData['scale_values'] : [];

                    foreach ($scaleValues as $scaleData) {
                        AssessmentIndicatorValue::query()->create([
                            'indicator_id' => $indicator->id,
                            'score_value' => $this->validator->normalizeDecimal($scaleData['score_value'] ?? 0, 4),
                            'label' => trim((string) ($scaleData['label'] ?? '')),
                            'description' => isset($scaleData['description']) && trim((string) $scaleData['description']) !== ''
                                ? trim((string) $scaleData['description'])
                                : null,
                        ]);
                    }
                }
            }
        }
    }

    private function nextVersionFor(AssessmentTemplate $source, string $name, int $positionId): int
    {
        $maxExisting = (int) AssessmentTemplate::withTrashed()
            ->where('position_id', $positionId)
            ->where('name', $name)
            ->max('version');

        return max($maxExisting, (int) $source->version) + 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(AssessmentTemplate $template): array
    {
        return [
            'id' => $template->id,
            'position_id' => $template->position_id,
            'name' => $template->name,
            'version' => $template->version,
            'total_weight' => (string) $template->total_weight,
            'status' => $template->status->value,
            'categories_count' => $template->categories()->count(),
        ];
    }
}
