<?php

namespace App\Domain\Organization\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class PostgresRlsManager
{
    private ?int $companyId = null;

    private ?int $userId = null;

    private bool $impersonating = false;

    public function setCompany(?int $companyId, bool $impersonating = false): void
    {
        $this->companyId = $companyId;
        $this->impersonating = $companyId !== null && $impersonating;

        $this->syncToConnection();
    }

    public function setUser(?int $userId): void
    {
        $this->userId = $userId;

        $this->syncToConnection();
    }

    public function apply(?int $companyId, ?int $userId = null, bool $impersonating = false): void
    {
        $this->companyId = $companyId;
        $this->userId = $userId;
        $this->impersonating = $companyId !== null && $impersonating;

        $this->syncToConnection();
    }

    public function clearCompany(): void
    {
        $this->companyId = null;
        $this->impersonating = false;

        $this->syncToConnection();
    }

    public function reset(): void
    {
        $this->companyId = null;
        $this->userId = null;
        $this->impersonating = false;

        $this->syncToConnection();
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runWith(?int $companyId, ?int $userId, bool $impersonating, callable $callback): mixed
    {
        $prevCompanyId = $this->companyId;
        $prevUserId = $this->userId;
        $prevImpersonating = $this->impersonating;

        $this->apply($companyId, $userId, $impersonating);

        try {
            return $callback();
        } finally {
            $this->apply($prevCompanyId, $prevUserId, $prevImpersonating);
        }
    }

    public function currentCompanySetting(): ?string
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return null;
        }

        $row = DB::connection()->selectOne("SELECT current_setting('app.company_id', true) AS value");

        return $row?->value;
    }

    private function syncToConnection(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        try {
            $connection->selectOne(
                "SELECT set_config('app.company_id', ?, false), set_config('app.user_id', ?, false), set_config('app.super_admin_impersonating', ?, false)",
                [
                    $this->companyId !== null ? (string) $this->companyId : '',
                    $this->userId !== null ? (string) $this->userId : '',
                    $this->impersonating ? 'true' : 'false',
                ],
            );
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), '25P02') || str_contains($e->getMessage(), 'current transaction is aborted')) {
                return;
            }

            throw $e;
        }
    }
}
