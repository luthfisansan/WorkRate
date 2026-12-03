<?php

namespace App\Domain\Organization\Console\Concerns;

use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;

trait RunsWithCompanyContext
{
    /**
     * @template TReturn
     *
     * @param  callable(CompanyContext): TReturn  $callback
     * @return TReturn
     */
    protected function runInCompanyContext(Company|int $company, callable $callback): mixed
    {
        return app(CompanyContext::class)->runAs($company, $callback);
    }
}
