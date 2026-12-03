<?php

namespace App\Domain\Organization\Services;

use App\Domain\Identity\Services\PermissionRegistrar;
use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Models\Company;

class CompanyContext
{
    public const SESSION_COMPANY_ID = 'active_company_id';

    public const SESSION_IMPERSONATING = 'impersonating_company';

    private ?Company $company = null;

    private bool $impersonating = false;

    public function set(?Company $company, bool $impersonating = false): void
    {
        $this->company = $company;
        $this->impersonating = $company !== null && $impersonating;
    }

    public function setById(int $companyId, bool $impersonating = false): Company
    {
        $company = Company::query()->active()->find($companyId);

        if ($company === null) {
            throw new MissingCompanyContextException(
                sprintf('Perusahaan dengan ID %d tidak ditemukan atau tidak aktif.', $companyId)
            );
        }

        $this->set($company, $impersonating);

        return $company;
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->getKey();
    }

    public function has(): bool
    {
        return $this->company !== null;
    }

    public function isImpersonating(): bool
    {
        return $this->impersonating;
    }

    public function clear(): void
    {
        $this->company = null;
        $this->impersonating = false;
        app(PermissionRegistrar::class)->flush();
    }

    /**
     * Jalankan callback dalam konteks perusahaan tertentu, lalu pulihkan konteks sebelumnya.
     *
     * @template TReturn
     *
     * @param  callable(CompanyContext): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Company|int $company, callable $callback, bool $impersonating = false): mixed
    {
        $previousCompany = $this->company;
        $previousImpersonating = $this->impersonating;

        try {
            if ($company instanceof Company) {
                $this->set($company, $impersonating);
            } else {
                $this->setById($company, $impersonating);
            }

            return $callback($this);
        } finally {
            $this->set($previousCompany, $previousImpersonating);
        }
    }
}
