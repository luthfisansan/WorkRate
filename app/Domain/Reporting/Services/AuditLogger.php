<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * Catat aksi ke tabel audit_logs secara generik lintas domain.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public static function record(
        string $action,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $companyId = null,
        ?int $userId = null,
        ?string $ipAddress = null,
    ): AuditLog {
        $companyContext = app(CompanyContext::class);
        $resolvedCompanyId = $companyId ?? $companyContext->id();
        $resolvedUserId = $userId ?? Auth::id();
        $resolvedIp = $ipAddress ?? (app()->runningInConsole() ? null : request()->ip());

        $resolvedNewValues = $newValues;

        if ($companyContext->isImpersonating()) {
            $resolvedNewValues = array_merge($resolvedNewValues ?? [], [
                'impersonated_by_super_admin' => true,
            ]);
        }

        return AuditLog::query()->create([
            'company_id' => $resolvedCompanyId,
            'user_id' => $resolvedUserId,
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues,
            'new_values' => $resolvedNewValues,
            'ip_address' => $resolvedIp,
            'created_at' => now(),
        ]);
    }
}
