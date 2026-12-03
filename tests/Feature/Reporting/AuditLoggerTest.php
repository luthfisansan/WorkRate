<?php

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\Services\AuditLogger;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies();
    }

    public function test_audit_logger_records_jsonb_values_and_resolves_context(): void
    {
        $this->actingAs($this->userA);

        $log = $this->inCompany($this->companyA, function () {
            return AuditLogger::record(
                action: 'company.updated',
                auditable: $this->companyA,
                oldValues: ['name' => 'Nama Lama'],
                newValues: ['name' => 'PT Nusantara Teknologi'],
                ipAddress: '127.0.0.1',
            );
        });

        $this->assertSame($this->companyA->id, $log->company_id);
        $this->assertSame($this->userA->id, $log->user_id);
        $this->assertSame(['name' => 'Nama Lama'], $log->fresh()->old_values);
        $this->assertSame(['name' => 'PT Nusantara Teknologi'], $log->fresh()->new_values);
        $this->assertSame('127.0.0.1', $log->ip_address);
    }

    public function test_audit_log_cannot_be_updated_or_deleted(): void
    {
        $log = AuditLogger::record(
            action: 'system.check',
            companyId: $this->companyA->id,
            userId: $this->userA->id,
        );

        $this->expectException(DomainException::class);

        $log->delete();
    }
}
