<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Contracts\LockedPeriodChecker;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseLockedPeriodChecker implements LockedPeriodChecker
{
    public function isDateLocked(int $companyId, CarbonInterface|string $date): bool
    {
        return $this->findLockedPeriodName($companyId, $date) !== null;
    }

    public function lockedPeriodName(int $companyId, CarbonInterface|string $date): ?string
    {
        return $this->findLockedPeriodName($companyId, $date);
    }

    private function findLockedPeriodName(int $companyId, CarbonInterface|string $date): ?string
    {
        if (! Schema::hasTable('assessment_periods')) {
            return null;
        }

        $targetDate = $date instanceof CarbonInterface
            ? $date->toDateString()
            : substr($date, 0, 10);

        $period = DB::table('assessment_periods')
            ->where('company_id', $companyId)
            ->where('status', 'locked')
            ->whereDate('start_date', '<=', $targetDate)
            ->whereDate('end_date', '>=', $targetDate)
            ->first(['period_name']);

        return $period?->period_name;
    }
}
