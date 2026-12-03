<?php

namespace Tests\Unit\Dss;

use App\Domain\Dss\SawCalculator;
use DomainException;
use PHPUnit\Framework\TestCase;

class SawCalculatorTest extends TestCase
{
    private SawCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new SawCalculator;
    }

    public function test_blueprint_example_case_produces_exact_scores_and_ranks(): void
    {
        $employees = [
            ['id' => 1, 'name' => 'E1'],
            ['id' => 2, 'name' => 'E2'],
            ['id' => 3, 'name' => 'E3'],
        ];

        $indicators = [
            ['id' => 'A', 'name' => 'Indikator A', 'criterion_type' => 'benefit', 'weight' => '60'],
            ['id' => 'B', 'name' => 'Indikator B', 'criterion_type' => 'cost', 'weight' => '40'],
        ];

        $rawMatrix = [
            1 => ['A' => 80, 'B' => 2],
            2 => ['A' => 100, 'B' => 4],
            3 => ['A' => 45, 'B' => 1],
        ];

        $output = $this->calculator->calculate($employees, $indicators, $rawMatrix);

        $this->assertSame([], $output['warnings']);
        $this->assertSame('68.0000', $output['results'][1]['final_score']);
        $this->assertSame('70.0000', $output['results'][2]['final_score']);
        $this->assertSame('67.0000', $output['results'][3]['final_score']);

        $this->assertSame(2, $output['results'][1]['rank']);
        $this->assertSame(1, $output['results'][2]['rank']);
        $this->assertSame(3, $output['results'][3]['rank']);

        // Cek normalized_score & final_contribution per indikator
        $this->assertSame('0.8000', $output['results'][1]['details']['A']['normalized_score']);
        $this->assertSame('48.0000', $output['results'][1]['details']['A']['final_contribution']);
        $this->assertSame('0.5000', $output['results'][1]['details']['B']['normalized_score']);
        $this->assertSame('20.0000', $output['results'][1]['details']['B']['final_contribution']);
    }

    public function test_benefit_with_zero_max_sets_normalized_score_to_zero(): void
    {
        $employees = [
            ['id' => 1, 'name' => 'E1'],
            ['id' => 2, 'name' => 'E2'],
        ];

        $indicators = [
            ['id' => 'A', 'name' => 'Poin Nol', 'criterion_type' => 'benefit', 'weight' => '100'],
        ];

        $rawMatrix = [
            1 => ['A' => 0],
            2 => ['A' => 0],
        ];

        $output = $this->calculator->calculate($employees, $indicators, $rawMatrix);

        $this->assertSame('0.0000', $output['results'][1]['details']['A']['normalized_score']);
        $this->assertSame('0.0000', $output['results'][2]['details']['A']['normalized_score']);
        $this->assertSame('0.0000', $output['results'][1]['final_score']);
    }

    public function test_cost_edge_cases_x_zero_and_min_zero_with_positive_x(): void
    {
        $employees = [
            ['id' => 1, 'name' => 'Tepat Waktu'],
            ['id' => 2, 'name' => 'Terlambat'],
        ];

        $indicators = [
            ['id' => 'L', 'name' => 'Keterlambatan', 'criterion_type' => 'cost', 'weight' => '100'],
        ];

        $rawMatrix = [
            1 => ['L' => 0],
            2 => ['L' => 3],
        ];

        $output = $this->calculator->calculate($employees, $indicators, $rawMatrix);

        // min kelompok = 0: untuk x=0 => r=1; untuk x>0 => r=0
        $this->assertSame('1.0000', $output['results'][1]['details']['L']['normalized_score']);
        $this->assertSame('100.0000', $output['results'][1]['final_score']);

        $this->assertSame('0.0000', $output['results'][2]['details']['L']['normalized_score']);
        $this->assertSame('0.0000', $output['results'][2]['final_score']);
    }

    public function test_null_raw_value_is_rejected_with_indicator_name(): void
    {
        $employees = [
            ['id' => 1, 'name' => 'Budi'],
            ['id' => 2, 'name' => 'Andi'],
        ];

        $indicators = [
            ['id' => 'A', 'name' => 'Kualitas Kode', 'criterion_type' => 'benefit', 'weight' => '100'],
        ];

        $rawMatrix = [
            1 => ['A' => 85],
            2 => ['A' => null],
        ];

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Kualitas Kode');

        $this->calculator->calculate($employees, $indicators, $rawMatrix);
    }

    public function test_normalized_ratio_is_capped_at_one_with_fixed_bounds(): void
    {
        $employees = [
            ['id' => 1, 'name' => 'E1'],
            ['id' => 2, 'name' => 'E2'],
        ];

        $indicators = [
            ['id' => 'B', 'name' => 'Poin', 'criterion_type' => 'benefit', 'weight' => '50', 'maximum_value' => '100'],
            ['id' => 'C', 'name' => 'Rework', 'criterion_type' => 'cost', 'weight' => '50', 'minimum_value' => '5'],
        ];

        // E1 melebihi maximum_value (140 > 100) dan lebih baik dari minimum_value (2 < 5) -> keduanya harus dipotong ke 1.0000
        $rawMatrix = [
            1 => ['B' => 140, 'C' => 2],
            2 => ['B' => 50, 'C' => 10],
        ];

        $output = $this->calculator->calculate($employees, $indicators, $rawMatrix);

        $this->assertSame('1.0000', $output['results'][1]['details']['B']['normalized_score']);
        $this->assertSame('1.0000', $output['results'][1]['details']['C']['normalized_score']);
        $this->assertSame('100.0000', $output['results'][1]['final_score']);

        $this->assertSame('0.5000', $output['results'][2]['details']['B']['normalized_score']);
        $this->assertSame('0.5000', $output['results'][2]['details']['C']['normalized_score']);
        $this->assertSame('50.0000', $output['results'][2]['final_score']);
    }

    public function test_single_employee_group_computes_and_emits_warning(): void
    {
        $employees = [
            ['id' => 1, 'name' => 'Solo'],
        ];

        $indicators = [
            ['id' => 'A', 'name' => 'Produktivitas', 'criterion_type' => 'benefit', 'weight' => '100'],
        ];

        $rawMatrix = [
            1 => ['A' => 75],
        ];

        $output = $this->calculator->calculate($employees, $indicators, $rawMatrix);

        $this->assertNotEmpty($output['warnings']);
        $this->assertStringContainsString('1 karyawan', $output['warnings'][0]);
        $this->assertSame('100.0000', $output['results'][1]['final_score']);
        $this->assertSame(1, $output['results'][1]['rank']);
    }

    public function test_tied_scores_receive_competition_ranking_1_2_2_4(): void
    {
        $employees = [
            ['id' => 1, 'name' => 'A'],
            ['id' => 2, 'name' => 'B'],
            ['id' => 3, 'name' => 'C'],
            ['id' => 4, 'name' => 'D'],
        ];

        $indicators = [
            ['id' => 'X', 'name' => 'Skor', 'criterion_type' => 'benefit', 'weight' => '100', 'maximum_value' => '100'],
        ];

        $rawMatrix = [
            1 => ['X' => 90],
            2 => ['X' => 80],
            3 => ['X' => 80],
            4 => ['X' => 70],
        ];

        $output = $this->calculator->calculate($employees, $indicators, $rawMatrix);

        $this->assertSame(1, $output['results'][1]['rank']);
        $this->assertSame(2, $output['results'][2]['rank']);
        $this->assertSame(2, $output['results'][3]['rank']);
        $this->assertSame(4, $output['results'][4]['rank']);
    }

    public function test_bcmath_handles_decimal_weights_precisely_and_rejects_non_100_sum(): void
    {
        $employees = [
            ['id' => 1, 'name' => 'E1'],
            ['id' => 2, 'name' => 'E2'],
        ];

        $validIndicators = [
            ['id' => '1', 'name' => 'I1', 'criterion_type' => 'benefit', 'weight' => '33.3333'],
            ['id' => '2', 'name' => 'I2', 'criterion_type' => 'benefit', 'weight' => '33.3333'],
            ['id' => '3', 'name' => 'I3', 'criterion_type' => 'benefit', 'weight' => '33.3334'],
        ];

        $output = $this->calculator->calculate($employees, $validIndicators, [
            1 => ['1' => 100, '2' => 100, '3' => 100],
            2 => ['1' => 50, '2' => 50, '3' => 50],
        ]);
        $this->assertSame('100.0000', $output['results'][1]['final_score']);

        $this->expectException(DomainException::class);
        $this->calculator->calculate($employees, [
            ['id' => '1', 'name' => 'I1', 'criterion_type' => 'benefit', 'weight' => '99.9999'],
        ], [
            1 => ['1' => 100],
            2 => ['1' => 50],
        ]);
    }
}
