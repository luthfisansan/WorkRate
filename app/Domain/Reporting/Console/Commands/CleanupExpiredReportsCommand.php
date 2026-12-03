<?php

namespace App\Domain\Reporting\Console\Commands;

use App\Domain\Reporting\Models\GeneratedReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupExpiredReportsCommand extends Command
{
    protected $signature = 'reports:cleanup-expired';

    protected $description = 'Hapus berkas dan rekaman laporan terjadwal yang telah melewati batas waktu kedaluwarsa.';

    public function handle(): int
    {
        $expiredReports = GeneratedReport::query()
            ->withoutGlobalScopes()
            ->where('expires_at', '<=', now())
            ->get();

        $deletedCount = 0;

        foreach ($expiredReports as $report) {
            if (filled($report->file_path) && Storage::disk('local')->exists($report->file_path)) {
                Storage::disk('local')->delete($report->file_path);
            }

            $report->delete();
            $deletedCount++;
        }

        $this->info("Membersihkan {$deletedCount} laporan kedaluwarsa.");

        return self::SUCCESS;
    }
}
