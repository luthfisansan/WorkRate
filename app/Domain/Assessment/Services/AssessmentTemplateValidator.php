<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Calculators\IndicatorCalculatorRegistry;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentTemplate;
use DomainException;

class AssessmentTemplateValidator
{
    public function __construct(
        private readonly IndicatorCalculatorRegistry $calculatorRegistry,
    ) {}

    /**
     * Validasi struktur payload kategori + indikator dengan presisi bcmath.
     *
     * @param  list<array<string, mixed>>  $categories
     * @return array{total_weight: string, errors: array<string, string>}
     */
    public function validateStructure(array $categories, TemplateStatus $targetStatus): array
    {
        $errors = [];
        $categoryTotal = '0.00';

        if ($categories === []) {
            $errors['categories'] = 'Template penilaian wajib memiliki minimal satu kategori.';

            return ['total_weight' => '0.00', 'errors' => $errors];
        }

        foreach ($categories as $catIndex => $category) {
            $catWeight = $this->normalizeDecimal($category['weight'] ?? 0, 2);

            if (bccomp($catWeight, '0.00', 2) <= 0 || bccomp($catWeight, '100.00', 2) > 0) {
                $errors["categories.{$catIndex}.weight"] = 'Bobot kategori harus lebih besar dari 0 dan maksimal 100.';
            }

            $categoryTotal = bcadd($categoryTotal, $catWeight, 2);
            $indicators = is_array($category['indicators'] ?? null) ? $category['indicators'] : [];

            if ($indicators === []) {
                $errors["categories.{$catIndex}.indicators"] = 'Setiap kategori wajib memiliki minimal satu indikator.';

                continue;
            }

            $indicatorTotal = '0.00';

            foreach ($indicators as $indIndex => $indicator) {
                $indWeight = $this->normalizeDecimal($indicator['weight'] ?? 0, 2);

                if (bccomp($indWeight, '0.00', 2) <= 0 || bccomp($indWeight, '100.00', 2) > 0) {
                    $errors["categories.{$catIndex}.indicators.{$indIndex}.weight"] = 'Bobot indikator harus lebih besar dari 0 dan maksimal 100.';
                }

                $indicatorTotal = bcadd($indicatorTotal, $indWeight, 2);

                $sourceType = IndicatorSourceType::tryFrom((string) ($indicator['source_type'] ?? ''));
                if ($sourceType === null) {
                    $errors["categories.{$catIndex}.indicators.{$indIndex}.source_type"] = 'Tipe sumber indikator tidak valid.';

                    continue;
                }

                $minVal = isset($indicator['minimum_value']) && $indicator['minimum_value'] !== '' && $indicator['minimum_value'] !== null
                    ? $this->normalizeDecimal($indicator['minimum_value'], 4)
                    : null;
                $maxVal = isset($indicator['maximum_value']) && $indicator['maximum_value'] !== '' && $indicator['maximum_value'] !== null
                    ? $this->normalizeDecimal($indicator['maximum_value'], 4)
                    : null;

                if ($minVal !== null && $maxVal !== null && bccomp($maxVal, $minVal, 4) < 0) {
                    $errors["categories.{$catIndex}.indicators.{$indIndex}.maximum_value"] = 'Nilai maksimum tidak boleh lebih kecil dari nilai minimum.';
                }

                if ($sourceType === IndicatorSourceType::Automatic || $sourceType === IndicatorSourceType::Hybrid) {
                    $calculatorKey = trim((string) ($indicator['calculator_key'] ?? ''));

                    if ($calculatorKey === '' || ! $this->calculatorRegistry->has($calculatorKey)) {
                        $errors["categories.{$catIndex}.indicators.{$indIndex}.calculator_key"] = 'Kalkulator otomatis wajib dipilih dari registry yang valid.';
                    }
                }

                if ($sourceType === IndicatorSourceType::Hybrid && ($minVal === null || $maxVal === null)) {
                    $errors["categories.{$catIndex}.indicators.{$indIndex}.minimum_value"] = 'Indikator hibrida wajib menetapkan rentang nilai minimum dan maksimum.';
                }

                if ($sourceType === IndicatorSourceType::Manual) {
                    $scaleValues = is_array($indicator['scale_values'] ?? null) ? $indicator['scale_values'] : [];

                    if ($scaleValues === []) {
                        $errors["categories.{$catIndex}.indicators.{$indIndex}.scale_values"] = 'Indikator manual wajib memiliki minimal satu pilihan nilai skala.';
                    }
                }
            }

            if ($targetStatus === TemplateStatus::Active && bccomp($indicatorTotal, '100.00', 2) !== 0) {
                $catName = trim((string) ($category['name'] ?? '')) ?: ('#'.($catIndex + 1));
                $errors["categories.{$catIndex}.weight_sum"] = "Total bobot indikator pada kategori \"{$catName}\" harus tepat 100 (saat ini {$indicatorTotal}).";
            }
        }

        if ($targetStatus === TemplateStatus::Active && bccomp($categoryTotal, '100.00', 2) !== 0) {
            $errors['categories_weight_sum'] = "Total bobot seluruh kategori harus tepat 100 (saat ini {$categoryTotal}).";
        }

        return [
            'total_weight' => $categoryTotal,
            'errors' => $errors,
        ];
    }

    /**
     * Pastikan template di database memenuhi aturan bobot 100 sebelum diaktifkan.
     */
    public function assertTemplateActivatable(AssessmentTemplate $template): void
    {
        $template->loadMissing('categories.indicators.scaleValues', 'categories.indicators.formulaConfig');

        $payload = [];
        foreach ($template->categories as $category) {
            $indicators = [];
            foreach ($category->indicators as $indicator) {
                $indicators[] = [
                    'name' => $indicator->name,
                    'weight' => $indicator->weight,
                    'source_type' => $indicator->source_type->value,
                    'criterion_type' => $indicator->criterion_type->value,
                    'calculator_key' => $indicator->formulaConfig?->calculator_key ?? $indicator->calculation_type,
                    'minimum_value' => $indicator->minimum_value,
                    'maximum_value' => $indicator->maximum_value,
                    'scale_values' => $indicator->scaleValues->map(fn ($v): array => [
                        'score_value' => $v->score_value,
                        'label' => $v->label,
                    ])->all(),
                ];
            }

            $payload[] = [
                'name' => $category->name,
                'weight' => $category->weight,
                'indicators' => $indicators,
            ];
        }

        $result = $this->validateStructure($payload, TemplateStatus::Active);

        if ($result['errors'] !== []) {
            throw new DomainException(reset($result['errors']));
        }
    }

    public function normalizeDecimal(mixed $value, int $scale = 2): string
    {
        return number_format((float) $value, $scale, '.', '');
    }
}
