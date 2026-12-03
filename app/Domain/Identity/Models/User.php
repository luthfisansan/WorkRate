<?php

namespace App\Domain\Identity\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function companyUsers(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_users')
            ->withPivot(['id', 'status'])
            ->withTimestamps();
    }

    public function activeCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_users')
            ->withPivot(['id', 'status'])
            ->wherePivot('status', CompanyUser::STATUS_ACTIVE)
            ->where('companies.status', Company::STATUS_ACTIVE)
            ->whereNull('companies.deleted_at')
            ->withTimestamps();
    }

    public function platformRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->whereNull('roles.company_id');
    }

    public function hasPlatformPermission(string $permissionCode): bool
    {
        return $this->platformRoles()
            ->whereHas('permissions', fn ($query) => $query->where('code', $permissionCode))
            ->exists();
    }

    public function hasActiveCompanyMembership(int $companyId): bool
    {
        return $this->companyUsers()
            ->where('company_id', $companyId)
            ->where('status', CompanyUser::STATUS_ACTIVE)
            ->whereHas('company', fn ($query) => $query->active())
            ->exists();
    }

    public function employeeInActiveCompany(): ?Employee
    {
        return app(CompanyContext::class)->employeeForUser($this);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
