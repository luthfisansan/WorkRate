<?php

namespace Tests\Support;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\CompanyRoleProvisioner;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;
use Database\Seeders\RbacSeeder;

trait WithMultiCompany
{
    protected Company $companyA;

    protected Company $companyB;

    protected User $userA;

    protected User $userB;

    protected function setUpTwoCompanies(bool $withRbac = false): void
    {
        if ($withRbac) {
            $this->seedRbac();
        }

        $this->companyA = Company::factory()->create([
            'name' => 'PT Nusantara Teknologi',
            'code' => 'NST',
        ]);

        $this->companyB = Company::factory()->create([
            'name' => 'PT Samudera Karya',
            'code' => 'SMK',
        ]);

        $this->userA = User::factory()->create([
            'name' => 'Andi Pratama',
            'email' => 'andi@nusantara.test',
        ]);

        $this->userB = User::factory()->create([
            'name' => 'Dewi Lestari',
            'email' => 'dewi@samudera.test',
        ]);

        CompanyUser::factory()->create([
            'company_id' => $this->companyA->id,
            'user_id' => $this->userA->id,
            'status' => CompanyUser::STATUS_ACTIVE,
        ]);

        CompanyUser::factory()->create([
            'company_id' => $this->companyB->id,
            'user_id' => $this->userB->id,
            'status' => CompanyUser::STATUS_ACTIVE,
        ]);
    }

    protected function seedRbac(): void
    {
        $this->seed(RbacSeeder::class);

        if (isset($this->companyA)) {
            app(CompanyRoleProvisioner::class)->provisionForCompany($this->companyA);
        }

        if (isset($this->companyB)) {
            app(CompanyRoleProvisioner::class)->provisionForCompany($this->companyB);
        }
    }

    protected function assignCompanyRole(User $user, Company $company, string $roleCode): CompanyUser
    {
        $membership = CompanyUser::query()->firstOrCreate(
            [
                'company_id' => $company->id,
                'user_id' => $user->id,
            ],
            [
                'status' => CompanyUser::STATUS_ACTIVE,
            ],
        );

        $role = Role::query()
            ->where('company_id', $company->id)
            ->where('code', $roleCode)
            ->firstOrFail();

        $membership->roles()->sync([$role->id]);

        return $membership;
    }

    protected function actingInCompany(User $user, Company $company, bool $impersonating = false): static
    {
        return $this->actingAs($user)->withSession([
            CompanyContext::SESSION_COMPANY_ID => $company->id,
            CompanyContext::SESSION_IMPERSONATING => $impersonating,
        ]);
    }

    /**
     * @template TReturn
     *
     * @param  callable(CompanyContext): TReturn  $callback
     * @return TReturn
     */
    protected function inCompany(Company|int $company, callable $callback): mixed
    {
        return app(CompanyContext::class)->runAs($company, $callback);
    }

    protected function createPlatformSuperAdmin(array $attributes = []): User
    {
        $this->seed(RbacSeeder::class);

        $role = Role::platformTemplates()
            ->where('code', RbacCatalog::ROLE_SUPER_ADMIN)
            ->firstOrFail();

        $user = User::factory()->create($attributes);
        $user->platformRoles()->syncWithoutDetaching([$role->id]);

        return $user;
    }
}
