<?php

namespace App\Domain\Organization\Jobs\Concerns;

use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Jobs\Middleware\SetCompanyContext;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Support\Facades\Auth;

trait InteractsWithCompany
{
    public ?int $companyId = null;

    public ?int $contextUserId = null;

    public bool $impersonatingCompany = false;

    protected function captureCompanyContext(?int $companyId = null): void
    {
        $context = app(CompanyContext::class);
        $resolvedCompanyId = $companyId ?? $context->id();

        if ($resolvedCompanyId === null) {
            throw new MissingCompanyContextException(
                sprintf('Konteks perusahaan aktif wajib ditetapkan sebelum mengirim job %s.', static::class)
            );
        }

        $this->companyId = $resolvedCompanyId;
        $this->contextUserId = Auth::id();
        $this->impersonatingCompany = $context->isImpersonating();
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new SetCompanyContext];
    }
}
