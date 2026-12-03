<?php

namespace App\Domain\Dss;

use App\Domain\Assessment\Enums\CriterionType;
use DomainException;

/**
 * Kalkulator metode Simple Additive Weighting (SAW) murni tanpa akses database.
 * Memakai bcmath untuk menghindari galat presisi floating-point pada bobot dan skor.
 */
class SawCalculator
{
    /**
     * Jalankan normalisasi, pembobotan SAW, dan peringkat kompetisi (1, 2, 2, 4).
     *
     * @param  list<array{id: int|string, name?: string}>  $employees
     * @param  list<array{
     *     id: int|string,
     *     name: string,
     *     criterion_type: CriterionType|string,
     *     weight: string|int|float,
     *     minimum_value?: string|int|float|null,
     *     maximum_value?: string|int|float|null
     * }>  $indicators
     * @param  array<int|string, array<int|string, string|int|float|null>>  $rawMatrix
     * @return array{
     *     results: array<int|string, array{
     *         employee_id: int|string,
     *         employee_name: string,
     *         final_score: string,
     *         rank: int,
     *         details: array<int|string, array{
     *             indicator_id: int|string,
     *             raw_value: string,
     *             normalized_score: string,
     *             weight_snapshot: string,
     *             final_contribution: string
     *         }>
     *     }>,
     *     ranked: list<array<string, mixed>>,
     *     normalization_parameters: array<int|string, array{
     *         indicator_id: int|string,
     *         name: string,
     *         criterion_type: string,
     *         weight: string,
     *         bound_type: string,
     *         reference_value: string
     *     }>,
     *     warnings: list<string>
     * }
     */
    public function calculate(array $employees, array $indicators, array $rawMatrix): array
    {
        if ($employees === []) {
            throw new DomainException('Tidak ada karyawan dalam kelompok untuk dihitung dengan metode SAW.');
        }

        if ($indicators === []) {
            throw new DomainException('Minimal satu indikator penilaian harus tersedia untuk perhitungan SAW.');
        }

        $warnings = [];
        if (count($employees) === 1) {
            $warnings[] = 'Kelompok penilaian hanya berisi 1 karyawan sehingga pembanding antar karyawan tidak bermakna; gunakan batas tetap indikator jika diperlukan.';
        }

        // Validasi penjumlahan bobot akhir indikator = 100.0000 memakai bcmath (tanpa float)
        $weightTotal = '0.0000';
        $normalizedIndicators = [];

        foreach ($indicators as $indicator) {
            $indId = $indicator['id'];
            $criterion = $indicator['criterion_type'] instanceof CriterionType
                ? $indicator['criterion_type']->value
                : (string) $indicator['criterion_type'];

            if (! in_array($criterion, [CriterionType::Benefit->value, CriterionType::Cost->value], true)) {
                throw new DomainException("Tipe kriteria indikator \"{$indicator['name']}\" tidak valid.");
            }

            $weight = $this->toDecimal($indicator['weight'], 4);
            $weightTotal = bcadd($weightTotal, $weight, 4);

            $minFixed = isset($indicator['minimum_value']) && $indicator['minimum_value'] !== '' && $indicator['minimum_value'] !== null
                ? $this->toDecimal($indicator['minimum_value'], 10)
                : null;
            $maxFixed = isset($indicator['maximum_value']) && $indicator['maximum_value'] !== '' && $indicator['maximum_value'] !== null
                ? $this->toDecimal($indicator['maximum_value'], 10)
                : null;

            $normalizedIndicators[$indId] = [
                'id' => $indId,
                'name' => $indicator['name'],
                'criterion_type' => $criterion,
                'weight' => $weight,
                'minimum_value' => $minFixed,
                'maximum_value' => $maxFixed,
            ];
        }

        if (bccomp($weightTotal, '100.0000', 4) !== 0) {
            throw new DomainException("Total bobot akhir seluruh indikator harus tepat 100,0000 (saat ini {$weightTotal}).");
        }

        // Validasi tidak ada nilai mentah null/kosong sebelum normalisasi
        $normalizedMatrix = [];
        foreach ($employees as $employee) {
            $empId = $employee['id'];
            $empName = $employee['name'] ?? ('#'.$empId);

            foreach ($normalizedIndicators as $indId => $indicator) {
                $rawValue = $rawMatrix[$empId][$indId] ?? null;

                if ($rawValue === null || (is_string($rawValue) && trim($rawValue) === '')) {
                    throw new DomainException("Nilai indikator \"{$indicator['name']}\" untuk karyawan \"{$empName}\" masih kosong; perhitungan SAW ditolak.");
                }

                $normalizedMatrix[$empId][$indId] = $this->toDecimal($rawValue, 10);
            }
        }

        // Hitung parameter normalisasi per indikator & normalisasi tiap sel
        $normalizationParams = [];
        $employeeResults = [];

        foreach ($employees as $employee) {
            $empId = $employee['id'];
            $employeeResults[$empId] = [
                'employee_id' => $empId,
                'employee_name' => $employee['name'] ?? ('#'.$empId),
                'final_score' => '0.0000',
                'rank' => 0,
                'details' => [],
            ];
        }

        foreach ($normalizedIndicators as $indId => $indicator) {
            $criterion = $indicator['criterion_type'];
            $weight = $indicator['weight'];
            $weightFraction = bcdiv($weight, '100', 10);

            if ($criterion === CriterionType::Benefit->value) {
                if ($indicator['maximum_value'] !== null) {
                    $reference = $indicator['maximum_value'];
                    $boundType = 'fixed_maximum';
                } else {
                    $reference = $this->groupMax($normalizedMatrix, $employees, $indId);
                    $boundType = 'group_max';
                }
            } else {
                if ($indicator['minimum_value'] !== null) {
                    $reference = $indicator['minimum_value'];
                    $boundType = 'fixed_minimum';
                } else {
                    $reference = $this->groupMin($normalizedMatrix, $employees, $indId);
                    $boundType = 'group_min';
                }
            }

            $normalizationParams[$indId] = [
                'indicator_id' => $indId,
                'name' => $indicator['name'],
                'criterion_type' => $criterion,
                'weight' => $weight,
                'bound_type' => $boundType,
                'reference_value' => $this->bcRound($reference, 4),
            ];

            foreach ($employees as $employee) {
                $empId = $employee['id'];
                $x = $normalizedMatrix[$empId][$indId];

                $r = $this->computeNormalizedRatio($criterion, $x, $reference);
                $rRounded = $this->bcRound($r, 4);

                // Kontribusi = (bobot akhir / 100) * r * 100 pada skala akhir 0-100
                $contributionExact = bcmul($weightFraction, bcmul($r, '100', 10), 10);
                $contributionRounded = $this->bcRound($contributionExact, 4);

                $employeeResults[$empId]['details'][$indId] = [
                    'indicator_id' => $indId,
                    'raw_value' => $this->bcRound($x, 4),
                    'normalized_score' => $rRounded,
                    'weight_snapshot' => $weight,
                    'final_contribution' => $contributionRounded,
                ];

                $employeeResults[$empId]['final_score'] = bcadd(
                    $employeeResults[$empId]['final_score'],
                    $contributionRounded,
                    4,
                );
            }
        }

        // Peringkat kompetisi (1, 2, 2, 4) diurutkan dari skor akhir terbesar
        $ranked = array_values($employeeResults);
        usort($ranked, static function (array $a, array $b): int {
            $cmp = bccomp($b['final_score'], $a['final_score'], 4);
            if ($cmp !== 0) {
                return $cmp;
            }

            return (string) $a['employee_id'] <=> (string) $b['employee_id'];
        });

        $previousScore = null;
        $currentRank = 0;

        foreach ($ranked as $index => &$row) {
            if ($index === 0 || bccomp($row['final_score'], (string) $previousScore, 4) !== 0) {
                $currentRank = $index + 1;
            }

            $row['rank'] = $currentRank;
            $employeeResults[$row['employee_id']]['rank'] = $currentRank;
            $previousScore = $row['final_score'];
        }
        unset($row);

        return [
            'results' => $employeeResults,
            'ranked' => $ranked,
            'normalization_parameters' => $normalizationParams,
            'warnings' => $warnings,
        ];
    }

    private function computeNormalizedRatio(string $criterion, string $x, string $reference): string
    {
        if ($criterion === CriterionType::Benefit->value) {
            // Kasus tepi: benefit dengan max <= 0 -> r = 0 untuk semua
            if (bccomp($reference, '0', 10) <= 0 || bccomp($x, '0', 10) <= 0) {
                return '0.0000000000';
            }

            $ratio = bcdiv($x, $reference, 10);

            return bccomp($ratio, '1', 10) > 0 ? '1.0000000000' : $ratio;
        }

        // Kasus tepi: cost dengan x = 0 -> r = 1
        if (bccomp($x, '0', 10) === 0) {
            return '1.0000000000';
        }

        // Kasus tepi: cost dengan min = 0 dan x > 0 -> r = 0
        if (bccomp($reference, '0', 10) <= 0) {
            return '0.0000000000';
        }

        $ratio = bcdiv($reference, $x, 10);

        return bccomp($ratio, '1', 10) > 0 ? '1.0000000000' : $ratio;
    }

    /**
     * @param  array<int|string, array<int|string, string>>  $matrix
     * @param  list<array{id: int|string, name?: string}>  $employees
     */
    private function groupMax(array $matrix, array $employees, int|string $indicatorId): string
    {
        $max = null;

        foreach ($employees as $employee) {
            $val = $matrix[$employee['id']][$indicatorId];
            if ($max === null || bccomp($val, $max, 10) > 0) {
                $max = $val;
            }
        }

        return $max ?? '0.0000000000';
    }

    /**
     * @param  array<int|string, array<int|string, string>>  $matrix
     * @param  list<array{id: int|string, name?: string}>  $employees
     */
    private function groupMin(array $matrix, array $employees, int|string $indicatorId): string
    {
        $min = null;

        foreach ($employees as $employee) {
            $val = $matrix[$employee['id']][$indicatorId];
            if ($min === null || bccomp($val, $min, 10) < 0) {
                $min = $val;
            }
        }

        return $min ?? '0.0000000000';
    }

    private function toDecimal(string|int|float $value, int $scale): string
    {
        if (is_int($value)) {
            return $value.'.'.str_repeat('0', $scale);
        }

        if (is_float($value)) {
            return number_format($value, $scale, '.', '');
        }

        $trimmed = trim($value);
        if (! is_numeric($trimmed)) {
            throw new DomainException("Nilai numerik \"{$trimmed}\" tidak valid untuk perhitungan SAW.");
        }

        return bcadd($trimmed, '0', $scale);
    }

    private function bcRound(string $number, int $precision): string
    {
        if (bccomp($number, '0', $precision + 2) >= 0) {
            return bcadd($number, '0.'.str_repeat('0', $precision).'5', $precision);
        }

        return bcsub($number, '0.'.str_repeat('0', $precision).'5', $precision);
    }
}
