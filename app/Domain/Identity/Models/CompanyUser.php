<?php

namespace App\Domain\Identity\Models;

use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;
use Database\Factories\CompanyUserFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CompanyUser extends Model
{
    /** @use HasFactory<CompanyUserFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'company_id',
        'user_id',
        'status',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'company_user_roles');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    #[Scope]
    protected function forActiveCompany(Builder $query): Builder
    {
        $companyId = app(CompanyContext::class)->id();

        if ($companyId === null) {
            throw new MissingCompanyContextException('Konteks perusahaan aktif diperlukan untuk query anggota perusahaan.');
        }

        return $query->where('company_id', $companyId);
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $companyId = app(CompanyContext::class)->id();

        if ($companyId === null) {
            throw new MissingCompanyContextException('Konteks perusahaan aktif diperlukan untuk binding anggota perusahaan.');
        }

        return $this->newQuery()
            ->where('company_id', $companyId)
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    protected static function newFactory(): CompanyUserFactory
    {
        return CompanyUserFactory::new();
    }
}
