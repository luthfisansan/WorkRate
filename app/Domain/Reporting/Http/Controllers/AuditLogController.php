<?php

namespace App\Domain\Reporting\Http\Controllers;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Models\AuditLog;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request, CompanyContext $companyContext): View
    {
        $company = $companyContext->company();
        $companyId = (int) $company->id;
        $timezone = $company->timezone ?? 'Asia/Jakarta';

        $actorFilter = $request->integer('user_id') ?: null;
        $actionFilter = trim((string) $request->query('action', ''));
        $typeFilter = trim((string) $request->query('auditable_type', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        $superAdminOnly = $request->boolean('super_admin_only');

        $query = AuditLog::query()
            ->where('company_id', $companyId)
            ->with(['user.platformRoles:id,code']);

        if ($actorFilter !== null) {
            $query->where('user_id', $actorFilter);
        }

        if ($actionFilter !== '') {
            $query->where('action', $actionFilter);
        }

        if ($typeFilter !== '') {
            $query->where('auditable_type', $typeFilter);
        }

        if ($dateFrom !== '') {
            $startUtc = CarbonImmutable::parse($dateFrom, $timezone)->startOfDay()->setTimezone('UTC');
            $query->where('created_at', '>=', $startUtc);
        }

        if ($dateTo !== '') {
            $endUtc = CarbonImmutable::parse($dateTo, $timezone)->endOfDay()->setTimezone('UTC');
            $query->where('created_at', '<=', $endUtc);
        }

        if ($superAdminOnly) {
            $query->where(function ($subQuery): void {
                $subQuery->where('action', 'like', 'platform.%')
                    ->orWhere('new_values->impersonated_by_super_admin', true);
            });
        }

        $logs = $query
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $companyUserIds = CompanyUser::query()
            ->where('company_id', $companyId)
            ->pluck('user_id')
            ->all();

        $logActorIds = AuditLog::query()
            ->where('company_id', $companyId)
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->all();

        $actors = User::query()
            ->whereIn('id', array_unique(array_merge($companyUserIds, $logActorIds)))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $actions = AuditLog::query()
            ->where('company_id', $companyId)
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        $auditableTypes = AuditLog::query()
            ->where('company_id', $companyId)
            ->whereNotNull('auditable_type')
            ->distinct()
            ->orderBy('auditable_type')
            ->pluck('auditable_type');

        return view('reporting.audit_logs.index', [
            'logs' => $logs,
            'actors' => $actors,
            'actions' => $actions,
            'auditableTypes' => $auditableTypes,
            'companyTimezone' => $timezone,
            'superAdminRoleCode' => RbacCatalog::ROLE_SUPER_ADMIN,
            'filters' => [
                'user_id' => $actorFilter,
                'action' => $actionFilter,
                'auditable_type' => $typeFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'super_admin_only' => $superAdminOnly,
            ],
        ]);
    }
}
