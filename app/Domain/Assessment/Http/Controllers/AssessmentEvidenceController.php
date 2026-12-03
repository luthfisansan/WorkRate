<?php

namespace App\Domain\Assessment\Http\Controllers;

use App\Domain\Assessment\Http\Requests\StoreAssessmentEvidenceRequest;
use App\Domain\Assessment\Models\AssessmentEvidence;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Services\AssessmentCollaborationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssessmentEvidenceController extends Controller
{
    public function __construct(
        private readonly AssessmentCollaborationService $collaborationService,
    ) {}

    public function store(StoreAssessmentEvidenceRequest $request, EmployeeAssessment $assessment): RedirectResponse
    {
        $this->collaborationService->storeEvidence(
            assessment: $assessment,
            file: $request->file('file'),
            description: $request->validated('description'),
            actor: $request->user(),
        );

        return back()->with('status', 'Bukti penilaian berhasil diunggah secara privat.');
    }

    public function download(Request $request, EmployeeAssessment $assessment, AssessmentEvidence $evidence): StreamedResponse
    {
        if ((int) $evidence->assessment_id !== (int) $assessment->id) {
            abort(404);
        }

        $user = $request->user();
        if (! $user->can('view', $assessment) && ! $user->can('evaluate', $assessment)) {
            abort(403);
        }

        if (! Storage::disk('local')->exists($evidence->file_path)) {
            abort(404, 'Berkas bukti penilaian tidak ditemukan.');
        }

        return Storage::disk('local')->download($evidence->file_path, $evidence->original_name);
    }

    public function destroy(Request $request, EmployeeAssessment $assessment, AssessmentEvidence $evidence): RedirectResponse
    {
        if ((int) $evidence->assessment_id !== (int) $assessment->id) {
            abort(404);
        }

        Gate::authorize('uploadEvidence', $assessment);

        $this->collaborationService->deleteEvidence($evidence, $request->user());

        return back()->with('status', 'Bukti penilaian berhasil dihapus.');
    }
}
