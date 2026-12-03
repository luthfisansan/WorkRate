<?php

namespace App\Domain\Employee\Models;

use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\EmployeeSchedule;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Services\CompanyContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PROBATION = 'probation';

    public const STATUS_CONTRACT = 'contract';

    public const STATUS_RESIGNED = 'resigned';

    public const STATUS_TERMINATED = 'terminated';

    protected $fillable = [
        'user_id',
        'name',
        'department_id',
        'position_id',
        'employee_number',
        'join_date',
        'employment_status',
    ];

    protected function casts(): array
    {
        return [
            'join_date' => 'date',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_ACTIVE => 'Aktif',
            self::STATUS_PROBATION => 'Masa Percobaan',
            self::STATUS_CONTRACT => 'Kontrak',
            self::STATUS_RESIGNED => 'Mengundurkan Diri',
            self::STATUS_TERMINATED => 'Diberhentikan',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function supervisorAssignments(): HasMany
    {
        return $this->hasMany(EmployeeSupervisor::class, 'employee_id');
    }

    public function subordinateAssignments(): HasMany
    {
        return $this->hasMany(EmployeeSupervisor::class, 'supervisor_id');
    }

    public function employeeSchedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class, 'employee_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'employee_id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'employee_id');
    }

    public function overtimeRequests(): HasMany
    {
        return $this->hasMany(OvertimeRequest::class, 'employee_id');
    }

    /**
     * Ambil jadwal kerja yang berlaku untuk karyawan pada tanggal tertentu.
     */
    public function scheduleAt(CarbonInterface|string|null $date = null): ?WorkSchedule
    {
        $targetDate = $this->resolveEffectiveDate($date);

        return $this->employeeSchedules()
            ->whereDate('effective_from', '<=', $targetDate)
            ->where(function ($query) use ($targetDate): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $targetDate);
            })
            ->with('workSchedule')
            ->orderByDesc('effective_from')
            ->first()
            ?->workSchedule;
    }

    /**
     * Ambil penugasan atasan yang berlaku pada tanggal tertentu.
     */
    public function supervisorAssignmentAt(CarbonInterface|string|null $date = null): ?EmployeeSupervisor
    {
        $targetDate = $this->resolveEffectiveDate($date);

        return $this->supervisorAssignments()
            ->whereDate('effective_from', '<=', $targetDate)
            ->where(function ($query) use ($targetDate): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $targetDate);
            })
            ->with([
                'supervisor.department:id,name,code',
                'supervisor.position:id,name,code',
            ])
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Ambil model Employee atasan yang berlaku pada tanggal tertentu.
     */
    public function supervisorAt(CarbonInterface|string|null $date = null): ?self
    {
        return $this->supervisorAssignmentAt($date)?->supervisor;
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(EmployeeAssessment::class, 'employee_id');
    }

    public function wasSupervisedByDuring(
        int $supervisorId,
        CarbonInterface|string $startDate,
        CarbonInterface|string $endDate,
    ): bool {
        $start = $startDate instanceof CarbonInterface ? $startDate->toDateString() : substr($startDate, 0, 10);
        $end = $endDate instanceof CarbonInterface ? $endDate->toDateString() : substr($endDate, 0, 10);

        if ($this->relationLoaded('supervisorAssignments')) {
            return $this->supervisorAssignments->contains(function (EmployeeSupervisor $assignment) use ($supervisorId, $start, $end): bool {
                if ((int) $assignment->supervisor_id !== $supervisorId) {
                    return false;
                }

                $from = $assignment->effective_from->toDateString();
                $until = $assignment->effective_until?->toDateString();

                return $from <= $end && ($until === null || $until >= $start);
            });
        }

        return $this->supervisorAssignments()
            ->where('supervisor_id', $supervisorId)
            ->whereDate('effective_from', '<=', $end)
            ->where(function ($query) use ($start): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $start);
            })
            ->exists();
    }

    /**
     * Ambil daftar bawahan langsung yang berlaku pada tanggal tertentu.
     *
     * @return Collection<int, Employee>
     */
    public function directSubordinatesAt(CarbonInterface|string|null $date = null): Collection
    {
        $targetDate = $this->resolveEffectiveDate($date);

        return self::query()
            ->whereHas('supervisorAssignments', function ($query) use ($targetDate): void {
                $query->where('supervisor_id', $this->id)
                    ->whereDate('effective_from', '<=', $targetDate)
                    ->where(function ($dateQuery) use ($targetDate): void {
                        $dateQuery->whereNull('effective_until')
                            ->orWhereDate('effective_until', '>=', $targetDate);
                    });
            })
            ->with([
                'department:id,name,code',
                'position:id,name,code',
                'user:id,email',
            ])
            ->orderBy('name')
            ->get();
    }

    private function resolveEffectiveDate(CarbonInterface|string|null $date): string
    {
        if ($date instanceof CarbonInterface) {
            return $date->toDateString();
        }

        if (is_string($date) && trim($date) !== '') {
            return CarbonImmutable::parse($date)->toDateString();
        }

        $timezone = app(CompanyContext::class)->company()?->timezone ?? 'Asia/Jakarta';

        return CarbonImmutable::now($timezone)->toDateString();
    }

    protected static function booted(): void
    {
        $flush = static function (): void {
            app(CompanyContext::class)->forgetEmployeeCache();
        };

        static::saved($flush);
        static::deleted($flush);
    }

    protected static function newFactory(): EmployeeFactory
    {
        return EmployeeFactory::new();
    }
}
