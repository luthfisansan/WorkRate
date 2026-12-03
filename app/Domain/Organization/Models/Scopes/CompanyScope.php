<?php

namespace App\Domain\Organization\Models\Scopes;

use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $companyId = app(CompanyContext::class)->id();

        if ($companyId === null) {
            throw new MissingCompanyContextException(
                sprintf('Konteks perusahaan aktif belum ditetapkan untuk query model %s.', $model::class)
            );
        }

        $builder->where($model->qualifyColumn('company_id'), $companyId);
    }
}
