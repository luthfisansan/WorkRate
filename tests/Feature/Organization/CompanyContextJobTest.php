<?php

namespace Tests\Feature\Organization;

use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Jobs\Middleware\SetCompanyContext;
use App\Domain\Organization\Models\Scopes\CompanyScope;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use stdClass;
use Tests\Fixtures\SampleCompanyJob;
use Tests\Fixtures\TenantItem;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class CompanyContextJobTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies();
        SampleCompanyJob::$observedCompanyId = null;

        if (! Schema::hasTable('test_tenant_items')) {
            Schema::create('test_tenant_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('name');
                $table->timestamps();
            });
        }
    }

    public function test_dispatching_company_job_without_context_throws_exception(): void
    {
        app(CompanyContext::class)->clear();

        $this->expectException(MissingCompanyContextException::class);

        new SampleCompanyJob('Job Gagal');
    }

    public function test_dispatched_job_restores_company_context_during_execution_and_clears_afterward(): void
    {
        $this->inCompany($this->companyA, function (): void {
            SampleCompanyJob::dispatch('Hasil Job A');
        });

        $this->assertSame($this->companyA->id, SampleCompanyJob::$observedCompanyId);
        $this->assertFalse(app(CompanyContext::class)->has());

        $item = TenantItem::withoutGlobalScope(CompanyScope::class)
            ->where('name', 'Hasil Job A')
            ->first();

        $this->assertNotNull($item);
        $this->assertSame($this->companyA->id, $item->company_id);
    }

    public function test_job_middleware_rejects_job_without_company_id(): void
    {
        $jobWithoutContext = new stdClass;

        $this->expectException(MissingCompanyContextException::class);

        (new SetCompanyContext)->handle($jobWithoutContext, static function (): void {});
    }
}
