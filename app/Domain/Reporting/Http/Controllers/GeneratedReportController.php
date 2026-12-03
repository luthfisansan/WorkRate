<?php

namespace App\Domain\Reporting\Http\Controllers;

use App\Domain\Reporting\Models\GeneratedReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GeneratedReportController extends Controller
{
    public function status(GeneratedReport $generatedReport): JsonResponse
    {
        Gate::authorize('view', $generatedReport);

        return response()->json([
            'id' => $generatedReport->id,
            'status' => $generatedReport->status->value,
            'status_label' => $generatedReport->status->label(),
            'status_color' => $generatedReport->status->badgeColor(),
            'is_downloadable' => $generatedReport->isDownloadable(),
            'download_url' => $generatedReport->isDownloadable()
                ? route('reports.generated.download', $generatedReport)
                : null,
            'original_name' => $generatedReport->original_name,
            'error_message' => $generatedReport->error_message,
        ]);
    }

    public function download(GeneratedReport $generatedReport): StreamedResponse|RedirectResponse
    {
        Gate::authorize('view', $generatedReport);

        if ($generatedReport->isExpired()) {
            return redirect()
                ->route('reports.index')
                ->withErrors(['report' => 'Berkas laporan ini telah kedaluwarsa. Silakan buat ulang.']);
        }

        if (! $generatedReport->isDownloadable() || ! Storage::disk('local')->exists((string) $generatedReport->file_path)) {
            return redirect()
                ->route('reports.index')
                ->withErrors(['report' => 'Berkas laporan belum siap atau sudah tidak tersedia di penyimpanan.']);
        }

        return Storage::disk('local')->download(
            (string) $generatedReport->file_path,
            $generatedReport->original_name ?? ('laporan-'.$generatedReport->id.'.'.$generatedReport->report_type->fileExtension()),
            [
                'Content-Type' => $generatedReport->mime_type ?? $generatedReport->report_type->mimeType(),
            ],
        );
    }
}
