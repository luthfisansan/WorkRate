<?php

namespace App\Domain\Work\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\ProjectMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMember extends Model
{
    /** @use HasFactory<ProjectMemberFactory> */
    use BelongsToCompany, HasFactory;

    public const ROLE_LEAD = 'lead';

    public const ROLE_MEMBER = 'member';

    public const ROLE_VIEWER = 'viewer';

    protected $fillable = [
        'project_id',
        'employee_id',
        'project_role',
    ];

    /**
     * @return array<string, string>
     */
    public static function roleLabels(): array
    {
        return [
            self::ROLE_LEAD => 'Penanggung Jawab',
            self::ROLE_MEMBER => 'Anggota',
            self::ROLE_VIEWER => 'Pengamat',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected static function newFactory(): ProjectMemberFactory
    {
        return ProjectMemberFactory::new();
    }
}
