<?php

namespace App\Domain\Organization\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Services\CompanyContext;

class PositionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('organization.view');
    }

    public function view(User $user, Position $position): bool
    {
        return $user->can('organization.view')
            && (int) $position->company_id === app(CompanyContext::class)->id();
    }

    public function create(User $user): bool
    {
        return $user->can('organization.manage');
    }

    public function update(User $user, Position $position): bool
    {
        return $user->can('organization.manage')
            && (int) $position->company_id === app(CompanyContext::class)->id();
    }

    public function delete(User $user, Position $position): bool
    {
        return $user->can('organization.manage')
            && (int) $position->company_id === app(CompanyContext::class)->id();
    }
}
