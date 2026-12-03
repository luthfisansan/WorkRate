<?php

namespace Tests\Feature\Organization;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Organization\Exceptions\ImmutableCompanyException;
use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Models\Scopes\CompanyScope;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\TenantItem;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class MultiCompanyIsolationTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies();

        if (! Schema::hasTable('test_tenant_items')) {
            Schema::create('test_tenant_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('name');
                $table->timestamps();
            });
        }

        Route::middleware(['web', 'auth', 'company.context'])->group(function (): void {
            Route::get('/_test/items', function () {
                return response()->json([
                    'items' => TenantItem::query()->orderBy('id')->get(['id', 'company_id', 'name']),
                ]);
            });

            Route::post('/_test/items', function (Request $request) {
                $item = TenantItem::query()->create([
                    'name' => $request->string('name')->toString(),
                ]);

                return response()->json($item->only(['id', 'company_id', 'name']), 201);
            });

            Route::get('/_test/items/{item}', function (TenantItem $item) {
                return response()->json($item->only(['id', 'company_id', 'name']));
            });

            Route::put('/_test/items/{item}', function (Request $request, TenantItem $item) {
                $item->update(['name' => $request->string('name')->toString()]);

                return response()->json($item->only(['id', 'company_id', 'name']));
            });

            Route::delete('/_test/items/{item}', function (TenantItem $item) {
                $item->delete();

                return response()->noContent();
            });
        });
    }

    public function test_user_a_cannot_read_update_or_delete_company_b_records(): void
    {
        $itemA = $this->inCompany($this->companyA, fn () => TenantItem::query()->create(['name' => 'Dokumen A']));
        $itemB = $this->inCompany($this->companyB, fn () => TenantItem::query()->create(['name' => 'Dokumen B']));

        $this->actingInCompany($this->userA, $this->companyA)
            ->getJson("/_test/items/{$itemA->id}")
            ->assertOk()
            ->assertJsonPath('name', 'Dokumen A');

        $this->actingInCompany($this->userA, $this->companyA)
            ->getJson("/_test/items/{$itemB->id}")
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->putJson("/_test/items/{$itemB->id}", ['name' => 'Diubah Paksa'])
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->deleteJson("/_test/items/{$itemB->id}")
            ->assertNotFound();

        $freshB = TenantItem::withoutGlobalScope(CompanyScope::class)->find($itemB->id);
        $this->assertNotNull($freshB);
        $this->assertSame('Dokumen B', $freshB->name);
    }

    public function test_company_id_in_body_query_or_header_is_ignored(): void
    {
        $this->inCompany($this->companyB, fn () => TenantItem::query()->create(['name' => 'Rahasia B']));

        $createResponse = $this->actingInCompany($this->userA, $this->companyA)
            ->withHeaders(['X-Company-Id' => (string) $this->companyB->id])
            ->postJson("/_test/items?company_id={$this->companyB->id}", [
                'name' => 'Item Baru A',
                'company_id' => $this->companyB->id,
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('company_id', $this->companyA->id);

        $listResponse = $this->actingInCompany($this->userA, $this->companyA)
            ->withHeaders(['X-Company-Id' => (string) $this->companyB->id])
            ->getJson("/_test/items?company_id={$this->companyB->id}");

        $listResponse->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.company_id', $this->companyA->id)
            ->assertJsonPath('items.0.name', 'Item Baru A');
    }

    public function test_non_member_is_rejected_with_403_when_switching_company(): void
    {
        $response = $this->actingAs($this->userA)->post(route('company.switch'), [
            'company_id' => $this->companyB->id,
        ]);

        $response->assertForbidden();
        $this->assertNull(session(CompanyContext::SESSION_COMPANY_ID));
    }

    public function test_inactive_or_suspended_member_is_rejected_with_403_when_switching_or_accessing_company(): void
    {
        CompanyUser::factory()->suspended()->create([
            'company_id' => $this->companyB->id,
            'user_id' => $this->userA->id,
        ]);

        $this->actingAs($this->userA)
            ->post(route('company.switch'), ['company_id' => $this->companyB->id])
            ->assertForbidden();

        $this->actingInCompany($this->userA, $this->companyB)
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_user_with_multiple_companies_can_switch_between_member_companies(): void
    {
        CompanyUser::factory()->create([
            'company_id' => $this->companyB->id,
            'user_id' => $this->userA->id,
            'status' => CompanyUser::STATUS_ACTIVE,
        ]);

        $response = $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('company.switch'), [
                'company_id' => $this->companyB->id,
            ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas(CompanyContext::SESSION_COMPANY_ID, $this->companyB->id);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'company.switched',
            'company_id' => $this->companyB->id,
            'user_id' => $this->userA->id,
        ]);
    }

    public function test_query_without_company_context_throws_exception(): void
    {
        app(CompanyContext::class)->clear();

        $this->expectException(MissingCompanyContextException::class);

        TenantItem::query()->get();
    }

    public function test_creating_model_without_company_context_throws_exception(): void
    {
        app(CompanyContext::class)->clear();

        $this->expectException(MissingCompanyContextException::class);

        TenantItem::query()->create(['name' => 'Tanpa Konteks']);
    }

    public function test_company_id_cannot_be_changed_after_creation(): void
    {
        $item = $this->inCompany($this->companyA, fn () => TenantItem::query()->create(['name' => 'Tetap di A']));

        $this->expectException(ImmutableCompanyException::class);

        $this->inCompany($this->companyA, function () use ($item): void {
            $item->company_id = $this->companyB->id;
            $item->save();
        });
    }
}
