<?php

namespace App\Domain\Organization\Jobs\Middleware;

use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Services\CompanyContext;
use Closure;

class SetCompanyContext
{
    public function handle(object $job, Closure $next): void
    {
        $companyId = $job->companyId ?? null;

        if ($companyId === null) {
            throw new MissingCompanyContextException(
                sprintf('Job %s tidak memiliki companyId untuk dijalankan.', $job::class)
            );
        }

        $impersonating = (bool) ($job->impersonatingCompany ?? false);

        app(CompanyContext::class)->runAs(
            (int) $companyId,
            static fn () => $next($job),
            $impersonating,
        );
    }
}
