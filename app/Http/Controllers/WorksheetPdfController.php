<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Support\AssessmentParticipant;
use App\Support\CurriculumMastery;
use App\Support\NumeracyWorksheets;
use Illuminate\Http\Request;

class WorksheetPdfController extends Controller
{
    public function __invoke(Request $request, Assessment $assessment)
    {
        $user = $request->user();
        abort_unless($user?->isApproved() && $assessment->worksheet_number, 404);
        $completed = $assessment->submissions()->where('user_id', $user->id)->whereNotNull('submitted_at')->exists();
        if ($user->isTeacher()) {
            abort_unless($assessment->created_by === $user->id, 404);
        } else {
            abort_unless($user->isStudent() && ($completed || ($assessment->status === 'published'
                && ! $assessment->isExpired() && AssessmentParticipant::matchesSection($assessment, $user))), 404);
            if (! $completed) CurriculumMastery::ensureUnlocked($user, $assessment);
        }
        $worksheet = NumeracyWorksheets::find($assessment->worksheet_number);
        $pdf = new \FPDF('L', 'mm', 'A4');
        foreach ($worksheet['pages'] as $page) {
            $pdf->AddPage();
            $pdf->Image(resource_path('worksheets/aral-g6/'.$page['image']), 5, 5, 287, 0);
        }
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->MultiCell(270, 7, "ARAL Mathematics - Grade 6\nDepartment of Education; materials adapted from iSipnayan (OSSFF).\nOriginal worksheet pages reproduced for assigned educational practice.\nKeep source credits and consult the accompanying attribution document.\n\nOffline use: write answers on paper and show them to your teacher.\nThis download does not submit answers or synchronize scores.");
        $pdf->Write(7, 'Open the original attribution document', route('worksheets.attribution'));

        return response($pdf->Output('S'), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="aral-grade6-worksheet-'.$assessment->worksheet_number.'.pdf"',
            'Cache-Control' => 'private, no-store']);
    }
}
