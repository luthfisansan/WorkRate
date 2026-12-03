<?php

namespace App\Domain\Attendance\Models;

use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\WorkScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkSchedule extends Model
{
    /** @use HasFactory<WorkScheduleFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'name',
        'start_time',
        'end_time',
        'late_tolerance_minutes',
    ];

    protected function casts(): array
    {
        return [
            'late_tolerance_minutes' => 'integer',
        ];
    }

    protected static function newFactory(): WorkScheduleFactory
    {
        return WorkScheduleFactory::new();
    }

    public function employeeSchedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class, 'work_schedule_id');
    }

    /**
     * Shift lintas hari terjadi bila jam selesai lebih awal dari jam mulai (mis. 22:00 s.d. 06:00).
     */
    public function isCrossDay(): bool
    {
        $start = substr((string) $this->start_time, 0, 8);
        $end = substr((string) $this->end_time, 0, 8);

        return $end !== '' && $start !== '' && $end < $start;
    }

    public function formattedRange(): string
    {
        return substr((string) $this->start_time, 0, 5).'–'.substr((string) $this->end_time, 0, 5);
    }
}
