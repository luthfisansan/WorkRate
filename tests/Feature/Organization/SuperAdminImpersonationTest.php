<?php

namespace Tests\Feature\Organization;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class SuperAdminImpersonationTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies();
    }

    public function test_super_admin_can_impersonate_company_explicitly_and_every_action_is_audited(): void
    {
        $superAdmin = $this->createPlatformSuperAdmin([
            'name' => 'Rina Wijaya',
            'email' => 'rina@platform.test',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('company.select'))
            ->assertOk()
            ->assertSeeText('Akses Lintas Perusahaan (Super Admin Platform)')
            ->assertSeeText('PT Nusantara Teknologi');

        $startResponse = $this->actingAs($superAdmin)->post(route('platform.impersonate.store'), [
            'company_id' => $this->companyA->id,
        ]);

        $startResponse->assertRedirect(route('dashboard'));
        $startResponse->assertSessionHas(CompanyContext::SESSION_COMPANY_ID, $this->companyA->id);
        $startResponse->assertSessionHas(CompanyContext::SESSION_IMPERSONATING, true);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'platform.impersonate_started',
            'company_id' => $this->companyA->id,
            'user_id' => $superAdmin->id,
        ]);

        $this->actingInCompany($superAdmin, $this->companyA, impersonating: true)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Mode Super Admin');

        $requestAudit = AuditLog::query()
            ->where('action', 'platform.impersonated_request')
            ->where('company_id', $this->companyA->id)
            ->where('user_id', $superAdmin->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($requestAudit);
        $this->assertSame('dashboard', $requestAudit->new_values['route'] ?? null);

        $exitResponse = $this->actingInCompany($superAdmin, $this->companyA, impersonating: true)
            ->post(route('platform.impersonate.destroy'));

        $exitResponse->assertRedirect(route('company.select'));
        $exitResponse->assertSessionMissing(CompanyContext::SESSION_COMPANY_ID);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'platform.impersonate_ended',
            'company_id' => $this->companyA->id,
            'user_id' => $superAdmin->id,
        ]);
    }

    public function test_regular_user_cannot_impersonate_company_and_receives_403(): void
    {
        $this->actingAs($this->userA)
            ->post(route('platform.impersonate.store'), [
                'company_id' => $this->companyB->id,
            ])
            ->assertForbidden();

        $this->actingInCompany($this->userA, $this->companyB, impersonating: true)
            ->get(route('dashboard'))
            ->assertForbidden();
    }
}
