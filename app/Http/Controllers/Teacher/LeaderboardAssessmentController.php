<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LeaderboardAssessmentController extends Controller
{
    public function update(Request $request, Assessment $assessment)
    {
        abort_unless($request->user()?->isTeacher() && $assessment->created_by === $request->user()->id, 403);
        $data = $request->validate(['leaderboard_enabled' => ['required', 'boolean']]);
        if ($data['leaderboard_enabled'] && $assessment->question_selection === 'automatic') {
            throw ValidationException::withMessages([
                'leaderboard_enabled' => 'Use a fixed assessment for rankings so classmates receive the same question set. Automatic assessments remain available for practice and progress tracking.',
            ]);
        }
        $assessment->update($data);

        return back()->with('status', $assessment->leaderboard_enabled
            ? 'Assessment included in the common leaderboard set.' : 'Assessment removed from the leaderboard set.');
    }
}
