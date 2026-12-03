<?php

namespace Tests\Fixtures;

use App\Domain\Organization\Jobs\Concerns\InteractsWithCompany;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SampleCompanyJob implements ShouldQueue
{
    use InteractsWithCompany, Queueable;

    public static ?int $observedCompanyId = null;

    public function __construct(public string $itemName, ?int $companyId = null)
    {
        $this->captureCompanyContext($companyId);
    }

    public function handle(CompanyContext $context): void
    {
        self::$observedCompanyId = $context->id();

        TenantItem::query()->create([
            'name' => $this->itemName,
        ]);
    }
}
