<?php

namespace App\Domain\Organization\Models\Concerns;

use App\Domain\Organization\Exceptions\ImmutableCompanyException;
use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Models\Scopes\CompanyScope;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            $companyId = app(CompanyContext::class)->id();

            if ($companyId === null) {
                throw new MissingCompanyContextException(
                    sprintf('Konteks perusahaan aktif belum ditetapkan saat membuat %s.', $model::class)
                );
            }

            $model->setAttribute('company_id', $companyId);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id')) {
                throw new ImmutableCompanyException(
                    sprintf('Kolom company_id pada %s tidak dapat diubah setelah data dibuat.', $model::class)
                );
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
