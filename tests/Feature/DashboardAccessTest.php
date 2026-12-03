<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_visiting_home_or_dashboard_redirects_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_without_company_membership_gets_403_on_dashboard(): void
    {
        $user = User::factory()->create([
            'name' => 'Tanpa Perusahaan',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertForbidden();
    }

    public function test_authenticated_user_with_single_company_is_automatically_bound_and_sees_dashboard(): void
    {
        $company = Company::factory()->create([
            'name' => 'PT Mandiri Sejahtera',
            'code' => 'MDS',
        ]);
        $user = User::factory()->create([
            'name' => 'Siti Rahma',
            'email' => 'siti@workrate.test',
            'is_active' => true,
        ]);
        CompanyUser::factory()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'status' => CompanyUser::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSeeText('Beranda WorkRate');
        $response->assertSeeText('Siti Rahma');
        $response->assertSeeText('PT Mandiri Sejahtera (MDS)');
    }

    public function test_authenticated_user_with_multiple_companies_redirects_to_company_selector(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $companyA = Company::factory()->create(['name' => 'PT Satu', 'code' => 'SAT']);
        $companyB = Company::factory()->create(['name' => 'PT Dua', 'code' => 'DUA']);

        CompanyUser::factory()->create(['company_id' => $companyA->id, 'user_id' => $user->id]);
        CompanyUser::factory()->create(['company_id' => $companyB->id, 'user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertRedirect(route('company.select'));
    }
}
