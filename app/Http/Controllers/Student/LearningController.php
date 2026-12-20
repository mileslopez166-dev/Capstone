<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LearningReview;
use App\Support\LearningPractice;
use App\Support\LearningRewards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LearningController extends Controller
{
    private function student(Request $request): void
    {
        abort_unless($request->user()?->isStudent() && $request->user()->isApproved(), 403);
    }

    public function index(Request $request)
    {
        $this->student($request);
        $subject = $request->validate(['subject' => 'nullable|in:literacy,numeracy'])['subject'] ?? 'numeracy';
        $review = LearningPractice::next($request->user(), $subject);

        return view('learning.student', [
            'subject' => $subject, 'review' => $review, 'question' => $review?->item->question,
            'rewards' => LearningRewards::summary($request->user()),
            'upcoming' => DB::table('learning_reviews as r')->join('learning_items as i', 'i.id', '=', 'r.item_id')
                ->where('r.user_id', $request->user()->id)->where('i.subject', $subject)->where('due_at', '>', now())
                ->orderBy('due_at')->limit(10)->get(['due_at', 'i.subject']),
        ]);
    }

    public function answer(Request $request, LearningReview $review)
    {
        $this->student($request);
        $data = $request->validate(['answer' => 'required|in:A,B,C,D', 'version' => 'required|integer|min:0', 'attempt_key' => 'required|uuid']);
        $result = LearningPractice::answer($request->user(), $review, $data);

        return redirect()->route('student.learning.index', ['subject' => $review->item->subject])
            ->with('learning_result', $result);
    }
}
