<?php

namespace App\Domain\Organization\Jobs\Middleware;

use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Organization\Services\PostgresRlsManager;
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
        $contextUserId = isset($job->contextUserId) ? (int) $job->contextUserId : null;
        $rlsManager = app(PostgresRlsManager::class);

        $rlsManager->setUser($contextUserId);

        try {
            app(CompanyContext::class)->runAs(
                (int) $companyId,
                static fn () => $next($job),
                $impersonating,
            );
        } finally {
            $rlsManager->reset();
        }
    }
}
