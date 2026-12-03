<?php

namespace App\Domain\Attendance\Contracts;

use Carbon\CarbonInterface;

interface LockedPeriodChecker
{
    public function isDateLocked(int $companyId, CarbonInterface|string $date): bool;

    public function lockedPeriodName(int $companyId, CarbonInterface|string $date): ?string;
}
