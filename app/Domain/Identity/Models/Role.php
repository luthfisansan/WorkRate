<?php

namespace App\Domain\Identity\Models;

use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'code',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    public function companyUsers(): BelongsToMany
    {
        return $this->belongsToMany(CompanyUser::class, 'company_user_roles');
    }

    public function isPlatformRole(): bool
    {
        return $this->company_id === null;
    }

    #[Scope]
    protected function forActiveCompany(Builder $query): Builder
    {
        $companyId = app(CompanyContext::class)->id();

        if ($companyId === null) {
            throw new MissingCompanyContextException('Konteks perusahaan aktif diperlukan untuk query role.');
        }

        return $query->where('company_id', $companyId);
    }

    #[Scope]
    protected function platformTemplates(Builder $query): Builder
    {
        return $query->whereNull('company_id');
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $companyId = app(CompanyContext::class)->id();

        if ($companyId === null) {
            throw new MissingCompanyContextException('Konteks perusahaan aktif diperlukan untuk binding role.');
        }

        return $this->newQuery()
            ->where('company_id', $companyId)
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }
}
