<?php

namespace Database\Factories;

use App\Domain\Attendance\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkSchedule>
 */
class WorkScheduleFactory extends Factory
{
    protected $model = WorkSchedule::class;

    public function definition(): array
    {
        return [
            'name' => 'Jadwal '.$this->faker->unique()->words(2, true),
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
        ];
    }

    public function nightShift(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Shift Malam '.$this->faker->unique()->numerify('##'),
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'late_tolerance_minutes' => 10,
        ]);
    }
}
