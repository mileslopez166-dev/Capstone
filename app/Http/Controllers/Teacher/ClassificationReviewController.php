<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentProgress;
use App\Models\AssessmentRetakeRequest;
use App\Models\AssessmentSubmission;
use App\Models\ClassificationReview;
use App\Models\PracticeCoinTransaction;
use App\Models\User;
use App\Support\ClassificationEvidence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClassificationReviewController extends Controller
{
    private function authorizeSubmission(Request $request, AssessmentSubmission $submission): void
    {
        abort_unless($request->user()->isTeacher() && $request->user()->isApproved(), 403);
        abort_unless((int) $submission->assessment?->created_by === (int) $request->user()->id, 404);
    }

    public function show(Request $request, AssessmentSubmission $submission)
    {
        $this->authorizeSubmission($request, $submission);

        return view('teacher.classification-review', [
            'submission' => $submission->load(['student', 'assessment', 'mlPrediction']),
            'comparison' => ClassificationEvidence::summary($submission),
            'history' => $submission->classificationReviews()->latest('id')->paginate(20),
        ]);
    }

    public function store(Request $request, AssessmentSubmission $submission)
    {
        $this->authorizeSubmission($request, $submission);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000'],
            'request_key' => ['required', 'uuid'], 'source_revision' => ['required', 'integer', 'min:0']]);
        DB::transaction(function () use ($request, $submission, $data): void {
            User::whereKey($submission->user_id)->lockForUpdate()->firstOrFail();
            $current = AssessmentSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            $existing = ClassificationReview::where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless($existing->assessment_submission_id === $submission->id && $existing->reviewed_by === $request->user()->id, 409);

                return;
            }
            abort_unless((int) $current->classification_revision === (int) $data['source_revision'], 409, 'The assessment was corrected. Reload before reviewing.');
            $state = ClassificationEvidence::snapshot($current);
            abort_unless($state['official']['level'] !== null, 422, 'Record the official classification before reviewing it.');
            ClassificationEvidence::record($current, $request->user(), 'reviewed', $data['reason'], $state, $data['request_key']);
        });

        return back()->with('status', 'Teacher review recorded. The formula-based result remains official.');
    }

    public function refresh(Request $request, AssessmentSubmission $submission)
    {
        $this->authorizeSubmission($request, $submission);
        $data = $request->validate(['source_revision' => ['required', 'integer', 'min:0']]);
        abort_unless((int) $submission->classification_revision === (int) $data['source_revision'], 409, 'The assessment was corrected. Reload before refreshing.');
        $success = ClassificationEvidence::refreshPrediction($submission, $request->user());

        return back()->with('status', $success ? 'ML prediction refreshed. Review any remaining disagreement.'
            : 'The prediction could not be refreshed. The official result is saved and remains authoritative.');
    }

    public function export(Request $request, AssessmentSubmission $submission)
    {
        $this->authorizeSubmission($request, $submission);

        return response()->streamDownload(function () use ($submission): void {
            $file = fopen('php://output', 'wb');
            fputcsv($file, ['review_id', 'submission_id', 'student_record_id', 'assessment_id', 'subject', 'attempt_number',
                'reviewer_record_id', 'action', 'reason', 'source_revision', 'official_before', 'official_after',
                'percentage_before', 'percentage_after', 'prediction_before', 'prediction_after',
                'current_prediction_after', 'model_after', 'recorded_at_utc'], ',', '"', '');
            foreach ($submission->classificationReviews()->orderBy('id')->cursor() as $review) {
                $before = $review->before_state;
                $after = $review->after_state;
                $reason = $review->reason;
                // Prevent spreadsheet formula execution in free text supplied by a reviewer.
                if (preg_match('/^[\s]*[=+@-]/u', $reason)) {
                    $reason = "'".$reason;
                }
                fputcsv($file, [$review->id, $submission->id, $submission->user_id, $submission->assessment_id,
                    $submission->assessment->subject, $submission->attempt_number, $review->reviewed_by,
                    $review->action, $reason, $review->source_revision, $before['official']['level'] ?? '',
                    $after['official']['level'] ?? '', $before['official']['percentage'] ?? '', $after['official']['percentage'] ?? '',
                    $before['prediction']['level'] ?? '', $after['prediction']['level'] ?? '',
                    ($after['prediction']['current'] ?? false) ? 'yes' : 'no', $after['prediction']['model_name'] ?? '',
                    $review->created_at->utc()->toIso8601String()], ',', '"', '');
            }
            fclose($file);
        }, 'classification-review-submission-'.$submission->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function recoveryExport(Request $request, Assessment $assessment)
    {
        abort_unless($request->user()->isTeacher() && $request->user()->isApproved(), 403);
        abort_unless((int) $assessment->created_by === (int) $request->user()->id, 404);
        $data = $request->validate(['student_id' => ['sometimes', 'integer', 'min:1']]);
        $studentId = $data['student_id'] ?? null;

        return response()->streamDownload(function () use ($assessment, $studentId): void {
            DB::transaction(function () use ($assessment, $studentId): void {
                $file = fopen('php://output', 'wb');
                fputcsv($file, ['captured_at_utc', 'assessment_id', 'student_record_id', 'progress_id', 'attempt_number',
                    'revision', 'answered_item_count', 'reading_seconds', 'timer_status', 'question_deadline_ms',
                    'worksheet_timer_count', 'earliest_worksheet_deadline_ms', 'submission_id', 'result_rows_for_attempt',
                    'reward_rows_for_result', 'reward_coins_for_result', 'reward_coins_for_assessment', 'retake_tokens_remaining'], ',', '"', '');
                $capturedAt = now()->utc()->toIso8601String();
                $submissions = AssessmentSubmission::where('assessment_id', $assessment->id)->get(['id', 'user_id', 'attempt_number']);
                $coins = PracticeCoinTransaction::whereIn('assessment_submission_id', $submissions->pluck('id'))->get(['assessment_submission_id', 'amount']);
                $tokens = AssessmentRetakeRequest::where('assessment_id', $assessment->id)->where('status', 'approved')->get(['user_id', 'remaining_tries']);
                $query = AssessmentProgress::where('assessment_id', $assessment->id)->when($studentId, fn ($query) => $query->where('user_id', $studentId));
                foreach ($query->lazyById(100) as $progress) {
                    $state = $progress->state ?? [];
                    $answered = count(array_filter($state['answers'] ?? [], fn ($answer) => $answer !== null && $answer !== ''));
                    foreach ($state['pages'] ?? [] as $page) {
                        $answered += count(array_filter($page['responses'] ?? [], fn ($fields) => is_array($fields) && count(array_filter($fields,
                            fn ($value) => $value !== null && $value !== '' && $value !== [] && $value !== false)) > 0));
                    }
                    $attempts = $submissions->where('user_id', $progress->user_id);
                    $reward = $coins->where('assessment_submission_id', $progress->submission_id);
                    $deadlines = array_values($state['game_timers'] ?? []);
                    fputcsv($file, [$capturedAt, $assessment->id, $progress->user_id, $progress->id, $progress->attempt_number,
                        $progress->revision, $answered, $state['reading_seconds'] ?? '', $state['timer_status'] ?? '',
                        $state['question_deadline_ms'] ?? '', count($deadlines), $deadlines ? min($deadlines) : '',
                        $progress->submission_id ?? '', $attempts->where('attempt_number', $progress->attempt_number)->count(),
                        $reward->count(), $reward->sum('amount'), $coins->whereIn('assessment_submission_id', $attempts->pluck('id'))->sum('amount'),
                        $tokens->where('user_id', $progress->user_id)->sum('remaining_tries')], ',', '"', '');
                }
                fclose($file);
            });
        }, 'attempt-evidence-assessment-'.$assessment->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
