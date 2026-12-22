<?php

use App\Http\Controllers\Admin\AiModelEvaluationController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\TokenRequestController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AssessmentRetakeRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\Student\AvatarController;
use App\Http\Controllers\Student\PracticeController as StudentPracticeController;
use App\Http\Controllers\Student\SearchController as StudentSearchController;
use App\Http\Controllers\Student\TutorController;
use App\Http\Controllers\Teacher\AiAssistantController;
use App\Http\Controllers\Teacher\EnrollmentRosterController;
use App\Http\Controllers\Teacher\InterventionPlanController;
use App\Http\Controllers\Teacher\LeaderboardAssessmentController;
use App\Http\Controllers\Teacher\PhilIriController;
use App\Http\Controllers\Teacher\PracticeController as TeacherPracticeController;
use App\Http\Controllers\Teacher\ProfilePhotoController;
use App\Http\Controllers\Teacher\SearchController as TeacherSearchController;
use App\Http\Controllers\Teacher\StudentController;
use App\Http\Controllers\WorksheetController;
use App\Models\Assessment;
use App\Models\AssessmentRetakeRequest;
use App\Models\AssessmentSubmission;
use App\Models\InterventionPlan;
use App\Models\User;
use App\Support\AssessmentScores;
use App\Support\InterventionFollowUp;
use App\Support\SectionCatalog;
use App\Support\StudentLeaderboard;
use App\Support\StudentProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route(auth()->user()->dashboardRouteName());
    }

    return redirect()->route('login');
});

Route::get('/dashboard', function () {
    return redirect()->route(auth()->user()->dashboardRouteName());
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/teacher/submissions/{submission}/classification-review', [\App\Http\Controllers\Teacher\ClassificationReviewController::class, 'show'])->name('teacher.classification-review.show');
    Route::post('/teacher/submissions/{submission}/classification-review', [\App\Http\Controllers\Teacher\ClassificationReviewController::class, 'store'])->name('teacher.classification-review.store');
    Route::post('/teacher/submissions/{submission}/classification-review/refresh', [\App\Http\Controllers\Teacher\ClassificationReviewController::class, 'refresh'])->middleware('throttle:5,1')->name('teacher.classification-review.refresh');
    Route::get('/teacher/submissions/{submission}/classification-review.csv', [\App\Http\Controllers\Teacher\ClassificationReviewController::class, 'export'])->name('teacher.classification-review.export');
    Route::get('/teacher/assessments/{assessment}/attempt-evidence.csv', [\App\Http\Controllers\Teacher\ClassificationReviewController::class, 'recoveryExport'])->name('teacher.assessment-evidence.export');
    Route::get('/student/learning', [\App\Http\Controllers\Student\LearningController::class, 'index'])->name('student.learning.index');
    Route::post('/student/learning/{review}', [\App\Http\Controllers\Student\LearningController::class, 'answer'])->name('student.learning.answer');
    Route::get('/teacher/learning', [\App\Http\Controllers\Teacher\LearningController::class, 'index'])->name('teacher.learning.index');
    Route::post('/teacher/learning/competencies', [\App\Http\Controllers\Teacher\LearningController::class, 'competency'])->name('teacher.learning.competency');
    Route::patch('/teacher/learning/competencies/{competency}', [\App\Http\Controllers\Teacher\LearningController::class, 'competency'])->name('teacher.learning.competency.update');
    Route::patch('/teacher/learning/assessments/{assessment}', [\App\Http\Controllers\Teacher\LearningController::class, 'map'])->name('teacher.learning.map');
    Route::post('/teacher/learning/items', [\App\Http\Controllers\Teacher\LearningController::class, 'item'])->name('teacher.learning.item');
    Route::post('/teacher/learning/calibrate', [\App\Http\Controllers\Teacher\LearningController::class, 'calibrate'])->middleware('throttle:3,1')->name('teacher.learning.calibrate');
    Route::get('/assessments/{assessment}/worksheet.pdf', \App\Http\Controllers\WorksheetPdfController::class)->name('worksheets.pdf');
    Route::get('/teacher/learning/demo', function () {
        abort_unless(auth()->user()?->isTeacher() && auth()->user()->isApproved(), 403);
        return view('learning.demo');
    })->name('teacher.learning.demo');
    Route::get('/school/enrollment-roster', [EnrollmentRosterController::class, 'index'])->name('enrollment-roster.index');
    Route::post('/school/enrollment-roster', [EnrollmentRosterController::class, 'store'])->name('enrollment-roster.store');
    Route::delete('/school/enrollment-roster/{enrollment}', [EnrollmentRosterController::class, 'destroy'])->name('enrollment-roster.destroy');
    Route::patch('/teacher/assessments/{assessment}/leaderboard', [LeaderboardAssessmentController::class, 'update'])->name('assessments.leaderboard');
});

Route::post('/notifications/mark-read', [NotificationController::class, 'markRead'])
    ->middleware(['auth', 'verified'])
    ->name('notifications.mark-read');

Route::post('/notifications/phone-subscription', [PushSubscriptionController::class, 'store'])
    ->middleware(['auth', 'verified', 'throttle:10,1'])
    ->name('notifications.phone-subscription.store');
Route::delete('/notifications/phone-subscription', [PushSubscriptionController::class, 'destroy'])
    ->middleware(['auth', 'verified', 'throttle:10,1'])
    ->name('notifications.phone-subscription.destroy');

Route::view('/support', 'support.developing')
    ->middleware(['auth', 'verified'])
    ->name('support.developing');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/student/tutor/{chat?}', [TutorController::class, 'index'])->whereNumber('chat')->name('student.tutor.index');
    Route::post('/student/tutor/messages', [TutorController::class, 'send'])->middleware('throttle:15,1')->name('student.tutor.send');
    Route::delete('/student/tutor/{chat}', [TutorController::class, 'destroy'])->whereNumber('chat')->name('student.tutor.destroy');
    Route::post('/student/tutor/{chat}/teacher-help', [TutorController::class, 'teacherHelp'])->whereNumber('chat')->middleware('throttle:3,1')->name('student.tutor.help');
    Route::post('/student/assessments/{assessment}/tutor', [TutorController::class, 'assessmentHelp'])->middleware('throttle:15,1')->name('student.assessments.tutor');
    Route::post('/student/submissions/{submission}/answers/{question}/help', [TutorController::class, 'answerReview'])
        ->whereNumber('submission')->whereNumber('question')->middleware('throttle:15,1')->name('student.answers.help');
    Route::get('/teacher/ai-assistant', [AiAssistantController::class, 'index'])->name('teacher.ai-assistant.index');
    Route::post('/teacher/ai-assistant/messages', [AiAssistantController::class, 'send'])->middleware('throttle:15,1')->name('teacher.ai-assistant.send');
    Route::post('/profile/teacher-photo', [ProfilePhotoController::class, 'store'])->middleware('throttle:10,1')->name('teacher.photo.store');
    Route::delete('/profile/teacher-photo', [ProfilePhotoController::class, 'destroy'])->name('teacher.photo.destroy');
    Route::get('/teachers/{teacher}/photo', [ProfilePhotoController::class, 'show'])->whereNumber('teacher')->name('teacher.photo.show');
    Route::get('/teacher/worksheets', [WorksheetController::class, 'index'])->name('worksheets.index');
    Route::get('/teacher/worksheet-reviews', [WorksheetController::class, 'reviews'])->name('worksheets.reviews');
    Route::get('/student/worksheet-mission', [WorksheetController::class, 'mission'])->name('worksheets.mission');
    Route::get('/teacher/worksheets/{number}', [WorksheetController::class, 'create'])->whereNumber('number')->name('worksheets.create');
    Route::post('/teacher/worksheets/{number}', [WorksheetController::class, 'store'])->whereNumber('number')->name('worksheets.store');
    Route::get('/worksheets/attribution', [WorksheetController::class, 'attribution'])->name('worksheets.attribution');
    Route::get('/worksheets/pages/{number}/{part}', [WorksheetController::class, 'image'])->whereNumber(['number', 'part'])->name('worksheets.image');
    Route::get('/worksheets/review/{attempt}', [WorksheetController::class, 'review'])->name('worksheets.review');
    Route::post('/worksheets/review/{attempt}', [WorksheetController::class, 'grade'])->name('worksheets.grade');
    Route::post('/student/worksheets/{assessment}/progress', [WorksheetController::class, 'save'])->name('worksheets.save');
    Route::post('/student/worksheets/{assessment}/submit', [WorksheetController::class, 'submit'])->name('worksheets.submit');
    Route::post('/student/worksheets/{assessment}/multiplication-table', [WorksheetController::class, 'multiplicationTable'])->middleware('throttle:5,1')->name('worksheets.table');

    Route::prefix('/teacher/assessments/{assessment}')->name('teacher.assessments.')->group(function () {
        Route::get('/start-with-student', [AssessmentController::class, 'startForStudent'])->name('start');
        Route::get('/students/{student}/take', [AssessmentController::class, 'showStudent'])->name('take');
        Route::post('/students/{student}/progress', [AssessmentController::class, 'saveStudentProgress'])->name('progress');
        Route::post('/students/{student}/submit', [AssessmentController::class, 'submitStudentAttempt'])->name('submit');
        Route::post('/students/{student}/worksheet/progress', [WorksheetController::class, 'save'])->name('worksheet.save');
        Route::post('/students/{student}/worksheet/submit', [WorksheetController::class, 'submit'])->name('worksheet.submit');
        Route::post('/students/{student}/worksheet/multiplication-table', [WorksheetController::class, 'multiplicationTable'])->middleware('throttle:5,1')->name('worksheet.table');
    });
    Route::get('/teacher/phil-iri/{submission}', [PhilIriController::class, 'show'])->name('teacher.phil-iri.show');
    Route::patch('/teacher/phil-iri/{submission}', [PhilIriController::class, 'update'])->name('teacher.phil-iri.update');
    Route::put('/teacher/interventions/{submission}', [InterventionPlanController::class, 'update'])->name('teacher.interventions.update');
    Route::get('/student/wardrobe', [AvatarController::class, 'edit'])->name('student.wardrobe.edit');
    Route::patch('/student/wardrobe', [AvatarController::class, 'update'])->name('student.wardrobe.update');
    Route::post('/student/wardrobe/purchase', [AvatarController::class, 'purchase'])->name('student.wardrobe.purchase');
    Route::get('/student/practice', [StudentPracticeController::class, 'index'])->name('student.practice.index');
    Route::get('/student/practice/{mission}', [StudentPracticeController::class, 'show'])->name('student.practice.show');
    Route::post('/student/practice/{mission}', [StudentPracticeController::class, 'submit'])->name('student.practice.submit');
    Route::get('/teacher/practice', [TeacherPracticeController::class, 'index'])->name('teacher.practice.index');
    Route::get('/teacher/practice/from/{submission}', [TeacherPracticeController::class, 'create'])->name('teacher.practice.create');
    Route::post('/teacher/practice/from/{submission}', [TeacherPracticeController::class, 'store'])->name('teacher.practice.store');
    Route::get('/teacher/practice/{mission}', [TeacherPracticeController::class, 'show'])->name('teacher.practice.show');
    Route::patch('/teacher/practice/{mission}/review', [TeacherPracticeController::class, 'review'])->name('teacher.practice.review');
    Route::post('/teacher/practice/{mission}/cancel', [TeacherPracticeController::class, 'cancel'])->name('teacher.practice.cancel');
});

$studentTargetSection = fn (User $student): ?string => SectionCatalog::targetKeyForLabel($student->section);

$visibleAssessmentsForStudent = function (User $student) use ($studentTargetSection) {
    $targetSection = $studentTargetSection($student);

    return Assessment::query()
        ->with('teacher')
        ->inActivityCatalog()
        ->where('status', 'published')
        ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
        ->whereDoesntHave('worksheetAttempts', fn ($query) => $query->where('user_id', $student->id)->whereNull('reviewed_at'))
        ->where(function ($query) use ($targetSection): void {
            $query->where('target_section', 'all')
                ->orWhereNull('target_section');

            if ($targetSection) {
                $query->orWhere('target_section', $targetSection);
            }
        });
};

$submissionAccuracy = fn (AssessmentSubmission $submission): ?int => AssessmentScores::percentage($submission);
$submissionAverage = fn (iterable $submissions): ?int => AssessmentScores::average($submissions);
Route::get('/teacher/dashboard', function () use ($submissionAverage) {
    $teacher = auth()->user();
    abort_unless($teacher?->isTeacher(), 403);

    $students = User::query()
        ->where('role', 'student')
        ->where('approval_status', 'approved')
        ->orderBy('name')
        ->get();

    $assessmentCount = Assessment::query()
        ->where('created_by', $teacher->id)
        ->count();

    $submissions = AssessmentSubmission::query()
        ->with(['student', 'assessment', 'mlPrediction'])
        ->forTeacher($teacher)
        ->latest('submitted_at')
        ->get();

    $students = $students->map(function (User $student) use ($submissions, $submissionAverage): User {
        $studentSubmissions = $submissions->where('user_id', $student->id);
        $student->completed_assessments_count = $studentSubmissions->count();
        $student->average_accuracy = $submissionAverage($studentSubmissions);
        $student->total_points = (int) $studentSubmissions->sum('points');

        return $student;
    });

    $dashboardMetrics = [
        'average_accuracy' => $submissionAverage($submissions),
        'students_with_results' => $submissions->pluck('user_id')->unique()->count(),
        'needs_attention' => $students->filter(fn (User $student): bool => $student->average_accuracy !== null && $student->average_accuracy < 75)->count(),
        'total_points' => (int) $submissions->sum('points'),
    ];

    $focusAreas = collect(['literacy' => 'Literacy', 'numeracy' => 'Numeracy'])
        ->map(function (string $label, string $subject) use ($submissions, $submissionAverage): array {
            $subjectSubmissions = $submissions->filter(fn ($submission): bool => ($submission->assessment?->subject ?? null) === $subject);

            return [
                'label' => $label,
                'accuracy' => $submissionAverage($subjectSubmissions),
            ];
        })
        ->values();

    return view('dashboard', [
        'students' => $students,
        'assessmentCount' => $assessmentCount,
        'dashboardMetrics' => $dashboardMetrics,
        'focusAreas' => $focusAreas,
        'submissions' => $submissions,
        'proficiencyCounts' => \App\Support\TeacherProficiencySummary::fromSubmissions($submissions),
        'recentSubmissions' => $submissions->take(5),
    ]);
})->middleware(['auth', 'verified'])->name('teacher.dashboard');

Route::get('/admin/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified'])
    ->name('admin.dashboard');

Route::get('/admin/search', SearchController::class)
    ->middleware(['auth', 'verified'])
    ->name('admin.search');

Route::prefix('/admin/ai-models')->middleware(['auth', 'verified'])->name('admin.ai-models.')->group(function () {
    Route::get('/', [AiModelEvaluationController::class, 'index'])->name('index');
    Route::post('/classification/evaluate', [AiModelEvaluationController::class, 'evaluateClassification'])->name('classification.evaluate');
    Route::post('/classification/{version}/activate', [AiModelEvaluationController::class, 'activateClassification'])->name('classification.activate');
    Route::post('/recommendations/evaluate', [AiModelEvaluationController::class, 'evaluateRecommendations'])->name('recommendations.evaluate');
    Route::post('/recommendations/activate', [AiModelEvaluationController::class, 'activateRecommendation'])->name('recommendations.activate');
    Route::post('/rollback', [AiModelEvaluationController::class, 'rollback'])->name('rollback');
});

Route::get('/admin/token-requests', [TokenRequestController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('admin.token-requests.index');

Route::post('/admin/token-requests/{user}/approve', [TokenRequestController::class, 'approve'])
    ->middleware(['auth', 'verified'])
    ->name('admin.token-requests.approve');

Route::post('/admin/token-requests/{user}/decline', [TokenRequestController::class, 'decline'])
    ->middleware(['auth', 'verified'])
    ->name('admin.token-requests.decline');

Route::post('/admin/profile-change-requests/{profileChangeRequest}/approve', [TokenRequestController::class, 'approveProfileChange'])
    ->middleware(['auth', 'verified'])
    ->name('admin.profile-change-requests.approve');

Route::post('/admin/profile-change-requests/{profileChangeRequest}/decline', [TokenRequestController::class, 'declineProfileChange'])
    ->middleware(['auth', 'verified'])
    ->name('admin.profile-change-requests.decline');

Route::post('/admin/users', [UserManagementController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.store');

Route::get('/admin/users/trash', [UserManagementController::class, 'trash'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.trash');

Route::delete('/admin/users/trash', [UserManagementController::class, 'emptyTrash'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.trash.empty');

Route::get('/admin/users/{user}/edit', [UserManagementController::class, 'edit'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.edit');

Route::patch('/admin/users/{user}', [UserManagementController::class, 'update'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.update');

Route::delete('/admin/users/bulk', [UserManagementController::class, 'bulkDestroy'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.bulk-destroy');

Route::delete('/admin/users/{user}', [UserManagementController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.destroy');

Route::post('/admin/users/{id}/restore', [UserManagementController::class, 'restore'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.restore');

Route::delete('/admin/users/{id}/force-delete', [UserManagementController::class, 'forceDelete'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.force-delete');

Route::get('/student/search', StudentSearchController::class)
    ->middleware(['auth', 'verified'])
    ->name('student.search');

Route::get('/student/dashboard', function () use ($visibleAssessmentsForStudent, $submissionAverage) {
    $student = auth()->user();
    abort_unless($student?->isStudent(), 403);
    app(\App\Support\NumeracyAttemptScorer::class)->backfillForStudent($student);

    $retakeAllowances = AssessmentRetakeRequest::query()
        ->where('user_id', $student->id)
        ->where('status', 'approved')
        ->where('remaining_tries', '>', 0)
        ->selectRaw('assessment_id, SUM(remaining_tries) as remaining_tries')->groupBy('assessment_id')
        ->pluck('remaining_tries', 'assessment_id');

    $pendingAssessments = $visibleAssessmentsForStudent($student)
        ->withCount(['submissions as student_attempts_count' => fn ($query) => $query->where('user_id', $student->id)])
        ->latest()
        ->get()
        ->filter(fn (Assessment $assessment): bool => $assessment->remainingIncludedAttempts($assessment->student_attempts_count) > 0 || ($retakeAllowances[$assessment->id] ?? 0) > 0)
        ->values();

    $submissions = AssessmentSubmission::query()
        ->with('assessment')
        ->where('user_id', $student->id)
        ->latest('submitted_at')
        ->get();

    $pendingAssessments = \App\Support\StudentTaskQueue::assessments($pendingAssessments, $student);
    $bestSubmissions = $submissions->groupBy('assessment_id')->map(fn ($attempts) => $attempts->sortByDesc('points')->first());
    $studentMetrics = [
        'pending_count' => $pendingAssessments->count(),
        'completed_count' => $bestSubmissions->count(),
        'average_accuracy' => $submissionAverage($bestSubmissions),
        'total_points' => (int) $bestSubmissions->sum('points'),
    ];

    return view('student.dashboard', [
        'pendingAssessments' => $pendingAssessments,
        'recentSubmissions' => $submissions->unique('assessment_id')->take(3),
        'evidenceSubmissions' => $submissions,
        'studentMetrics' => $studentMetrics,
        'readingProgress' => StudentProgress::literacy($submissions),
        'numeracyProgress' => StudentProgress::numeracy($submissions),
        'nextTask' => \App\Support\StudentTaskQueue::next($pendingAssessments, $student),
        'practiceCount' => \App\Models\PracticeMission::where('student_id', $student->id)->where('status', 'assigned')->count(),
        'coinBalance' => $student->practiceCoinBalance(),
    ]);
})->middleware(['auth', 'verified'])->name('student.dashboard');

Route::get('/student/activities', function () use ($visibleAssessmentsForStudent, $submissionAccuracy) {
    $student = auth()->user();
    abort_unless($student?->isStudent(), 403);
    app(\App\Support\NumeracyAttemptScorer::class)->backfillForStudent($student);
    $subject = request()->query('subject');
    if ($subject !== null && ! in_array($subject, ['literacy', 'numeracy'], true)) {
        return redirect()->route('student.activities');
    }

    $retakeAllowances = AssessmentRetakeRequest::query()
        ->where('user_id', $student->id)
        ->where('status', 'approved')
        ->where('remaining_tries', '>', 0)
        ->selectRaw('assessment_id, SUM(remaining_tries) as remaining_tries')->groupBy('assessment_id')
        ->pluck('remaining_tries', 'assessment_id');

    $latestRequests = AssessmentRetakeRequest::query()
        ->where('user_id', $student->id)
        ->latest()
        ->get()
        ->unique('assessment_id')
        ->keyBy('assessment_id');

    $visibleAssessments = $visibleAssessmentsForStudent($student)
        ->withCount(['submissions as student_attempts_count' => fn ($query) => $query->where('user_id', $student->id)])
        ->latest()
        ->get();

    $pendingAssessments = $visibleAssessments
        ->filter(fn (Assessment $assessment): bool => $assessment->remainingIncludedAttempts($assessment->student_attempts_count) > 0 || ($retakeAllowances[$assessment->id] ?? 0) > 0)
        ->values();

    $completedSubmissions = AssessmentSubmission::query()
        ->with(['assessment.teacher', 'coinReward', 'mlPrediction'])
        ->where('user_id', $student->id)
        ->latest('submitted_at')
        ->get()
        ->groupBy('assessment_id')
        ->map(function ($attempts) use ($submissionAccuracy, $retakeAllowances, $latestRequests) {
            $latestAttempt = $attempts->first();
            $latestAttempt->attempts_count = $attempts->count();
            $latestAttempt->accuracy = $submissionAccuracy($latestAttempt);
            $includedRemaining = $latestAttempt->assessment?->remainingIncludedAttempts($attempts->count()) ?? 0;
            $latestAttempt->remaining_retake_tries = $includedRemaining === PHP_INT_MAX
                ? PHP_INT_MAX
                : $includedRemaining + (int) ($retakeAllowances[$latestAttempt->assessment_id] ?? 0);
            $latestAttempt->latest_retake_request = $latestRequests[$latestAttempt->assessment_id] ?? null;
            $answers = collect($latestAttempt->answers ?? []);
            $latestAttempt->review_items = collect($latestAttempt->questionsForReview())
                ->values()
                ->map(function (array $question, int $index) use ($answers): array {
                    $selectedLetter = (string) ($answers->get($index) ?? $answers->get((string) $index) ?? '');
                    $correctLetter = (string) ($question['correct_answer'] ?? '');
                    $options = $question['answers'] ?? [];

                    return [
                        'number' => $index + 1,
                        'question' => $question['question'] ?? 'Question',
                        'selected_letter' => $selectedLetter,
                        'selected_text' => $selectedLetter !== '' ? ($options[$selectedLetter] ?? 'Answer '.$selectedLetter) : 'No answer',
                        'correct_letter' => $correctLetter,
                        'correct_text' => $correctLetter !== '' ? ($options[$correctLetter] ?? 'Answer '.$correctLetter) : 'No correct answer set',
                        'is_correct' => $selectedLetter !== '' && $selectedLetter === $correctLetter,
                    ];
                });
            $latestAttempt->wrong_review_items = $latestAttempt->review_items
                ->filter(fn (array $item): bool => ! $item['is_correct'])
                ->values();

            return $latestAttempt;
        })
        ->values();

    $recommendations = \App\Models\LearningRecommendation::query()
        ->with('assessment.teacher')
        ->where('student_id', $student->id)->where('status', 'active')
        ->orderByDesc('score')->get()
        ->filter(fn ($recommendation) => $recommendation->assessment
            && $visibleAssessments->contains('id', $recommendation->assessment_id)
            && ($subject === null || $recommendation->assessment->subject === $subject))
        ->take(5)->values();

    return view('student.activities', [
        'subject' => $subject,
        'subjectCounts' => $pendingAssessments->countBy('subject'),
        'pendingAssessments' => \App\Support\StudentTaskQueue::assessments($subject ? $pendingAssessments->where('subject', $subject)->values() : collect(), $student),
        'completedSubmissions' => $subject ? $completedSubmissions->filter(fn ($submission) => $submission->assessment?->subject === $subject)->values() : $completedSubmissions,
        'recommendations' => $recommendations,
    ]);
})->middleware(['auth', 'verified'])->name('student.activities');

Route::get('/student/assessments/{assessment}', [AssessmentController::class, 'showStudent'])
    ->middleware(['auth', 'verified'])->name('student.assessments.show');
Route::post('/student/assessments/{assessment}/progress', [AssessmentController::class, 'saveStudentProgress'])
    ->middleware(['auth', 'verified'])->name('student.assessments.progress');
Route::post('/student/assessments/{assessment}/submit', [AssessmentController::class, 'submitStudentAttempt'])
    ->middleware(['auth', 'verified'])
    ->name('student.assessments.submit');
Route::post('/student/assessments/{assessment}/retake-request', [AssessmentRetakeRequestController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('student.assessments.retake-request');

Route::get('/student/leaderboard/{scope?}', function (?string $scope = 'all') {
    $student = auth()->user();
    abort_unless($student?->isStudent(), 403);

    $scopes = [
        'all' => 'All Sections',
        ...SectionCatalog::targets(),
    ];

    abort_unless(array_key_exists($scope, $scopes), 404);

    $subject = request()->query('subject');
    abort_unless($subject === null || in_array($subject, ['literacy', 'numeracy'], true), 404);
    $section = $scope === 'all' ? null : $scopes[$scope];
    $fullLeaderboard = StudentLeaderboard::entries($section, $subject);

    $currentStudentEntry = $fullLeaderboard->firstWhere('student.id', $student->id);
    $currentStudentRank = $currentStudentEntry['rank'] ?? null;

    return view('student.leaderboard', [
        'scope' => $scope,
        'scopeLabel' => $scopes[$scope],
        'subject' => $subject,
        'rankedAssessments' => StudentLeaderboard::assessments($section, $subject),
        'leaderboard' => $fullLeaderboard->take(10)->values(),
        'currentStudentRank' => $currentStudentRank,
        'currentStudentEntry' => $currentStudentEntry,
        'totalRankedStudents' => $fullLeaderboard->count(),
    ]);
})->middleware(['auth', 'verified'])->name('student.leaderboard');

Route::get('/student/rewards', function () use ($submissionAccuracy, $submissionAverage) {
    $student = auth()->user();
    abort_unless($student?->isStudent(), 403);

    $submissions = AssessmentSubmission::query()
        ->with('assessment')
        ->where('user_id', $student->id)
        ->latest('submitted_at')
        ->get();
    $overallEntry = StudentLeaderboard::entries()->firstWhere('student.id', $student->id);
    $sectionEntry = filled($student->section)
        ? StudentLeaderboard::entries($student->section)->firstWhere('student.id', $student->id)
        : null;
    $rank = $overallEntry['rank'] ?? null;
    $tier = match ($rank) {
        1 => ['label' => 'Flaming', 'icon' => 'local_fire_department'],
        2 => ['label' => 'Diamond', 'icon' => 'diamond'],
        3 => ['label' => 'Platinum', 'icon' => 'workspace_premium'],
        4 => ['label' => 'Gold', 'icon' => 'military_tech'],
        5 => ['label' => 'Silver', 'icon' => 'shield'],
        default => $rank ? ['label' => 'Bronze', 'icon' => 'editor_choice'] : ['label' => 'Unranked', 'icon' => 'hourglass_empty'],
    };

    return view('student.rewards', [
        'recentSubmissions' => $submissions->take(5),
        'leaderboardStatus' => [
            'rank' => $rank,
            'section_rank' => $sectionEntry['rank'] ?? null,
            'tier' => $tier,
            'points' => $overallEntry['points'] ?? 0,
            'ranking_score' => $overallEntry['ranking_score'] ?? null,
            'completed' => $overallEntry['completed'] ?? 0,
            'accuracy' => $overallEntry['accuracy'] ?? null,
        ],
        'studentMetrics' => [
            'completed_count' => $submissions->count(),
            'saved_results' => $submissions->count(),
            'average_accuracy' => $submissionAverage($submissions),
            'total_points' => (int) $submissions->sum('points'),
            'rewards_available' => $submissions->filter(fn ($submission) => ($submissionAccuracy($submission) ?? 0) >= 75)->count(),
        ],
    ]);
})->middleware(['auth', 'verified'])->name('student.rewards');

Route::get('/teacher/search', TeacherSearchController::class)
    ->middleware(['auth', 'verified'])
    ->name('teacher.search');

Route::get('/teacher/students', function () use ($submissionAverage) {
    $teacher = auth()->user();
    abort_unless($teacher?->isTeacher(), 403);

    $section = request()->query('section', 'all');
    abort_unless(in_array($section, ['all', ...SectionCatalog::labels()], true), 404);

    $teacherSubmissions = AssessmentSubmission::query()
        ->with('assessment')
        ->forTeacher($teacher)
        ->get();

    $activeStudentIds = DB::table('sessions')
        ->whereNotNull('user_id')
        ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->timestamp)
        ->pluck('user_id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    $students = User::query()
        ->where('role', 'student')
        ->where('approval_status', 'approved')
        ->when($section !== 'all', fn ($query) => $query->where('section', $section))
        ->orderBy('name')
        ->get()
        ->map(function (User $student) use ($teacherSubmissions, $submissionAverage, $activeStudentIds): User {
            $studentSubmissions = $teacherSubmissions->where('user_id', $student->id);
            $student->completed_assessments_count = $studentSubmissions->count();
            $student->average_accuracy = $submissionAverage($studentSubmissions);
            $student->is_online = in_array($student->id, $activeStudentIds, true);

            return $student;
        });

    return view('students.index', [
        'pendingStudents' => User::query()
            ->where('role', 'student')
            ->where('approval_status', 'pending')
            ->when(
                filled($teacher->section),
                fn ($query) => $query->where('section', $teacher->section),
                fn ($query) => $query->whereRaw('1 = 0')
            )
            ->oldest()
            ->get(),
        'students' => $students,
        'sections' => SectionCatalog::labels(),
        'selectedSection' => $section,
    ]);
})->middleware(['auth', 'verified'])->name('students.index');

Route::post('/teacher/students', [StudentController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('students.store');

Route::get('/teacher/students/create', [StudentController::class, 'create'])
    ->middleware(['auth', 'verified'])
    ->name('students.create');

Route::post('/teacher/students/{student}/enrollment/approve', [StudentController::class, 'approveEnrollment'])
    ->middleware(['auth', 'verified'])
    ->name('students.enrollment.approve');

Route::post('/teacher/students/{student}/enrollment/decline', [StudentController::class, 'declineEnrollment'])
    ->middleware(['auth', 'verified'])
    ->name('students.enrollment.decline');

Route::get('/teacher/students/{student}/ml-level', function (User $student, \App\Support\MLPredictionService $ml) {
    abort_unless(auth()->user()?->isTeacher(), 403);
    abort_unless($student->isStudent() && $student->isApproved(), 404);

    return response()->json($ml->overallForStudent(auth()->user(), $student))
        ->header('Cache-Control', 'private, no-store');
})->middleware(['auth', 'verified'])->name('students.ml-level');

Route::get('/teacher/students/{student}', function (User $student) use ($submissionAverage) {
    $teacher = auth()->user();
    abort_unless($teacher?->isTeacher(), 403);
    abort_unless($student->isStudent(), 404);

    $submissions = AssessmentSubmission::query()
        ->with(['assessment', 'interventionPlan.followUpAssessment', 'interventionPlan.followUpSubmission.assessment'])
        ->forStudent($student)
        ->forTeacher($teacher)
        ->latest('submitted_at')
        ->get();

    $studentMetrics = [
        'completed_count' => $submissions->count(),
        'average_accuracy' => $submissionAverage($submissions),
        'total_points' => (int) $submissions->sum('points'),
    ];

    $studentIsOnline = DB::table('sessions')
        ->where('user_id', $student->id)
        ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->timestamp)
        ->exists();

    $assessmentRequests = AssessmentRetakeRequest::query()
        ->with('assessment')
        ->where('user_id', $student->id)
        ->whereHas('assessment', fn ($query) => $query->where('created_by', $teacher->id))
        ->latest()
        ->get();

    $subjectBreakdown = collect(['literacy' => 'Literacy', 'numeracy' => 'Numeracy'])
        ->map(function (string $label, string $subject) use ($submissions, $submissionAverage): array {
            $subjectSubmissions = $submissions->filter(fn ($submission): bool => ($submission->assessment?->subject ?? null) === $subject);

            return [
                'label' => $label,
                'accuracy' => $submissionAverage($subjectSubmissions),
                'count' => $subjectSubmissions->count(),
            ];
        })
        ->values();

    return view('students.show', [
        'followUpAssessments' => InterventionFollowUp::availableAssessments($teacher, $student),
        'student' => $student,
        'submissions' => $submissions,
        'studentMetrics' => $studentMetrics,
        'subjectBreakdown' => $subjectBreakdown,
        'readingProgress' => StudentProgress::literacy($submissions),
        'numeracyProgress' => StudentProgress::numeracy($submissions),
        'studentIsOnline' => $studentIsOnline,
        'assessmentRequests' => $assessmentRequests,
        'assistedAssessments' => $student->isApproved() ? $teacher->createdAssessments()->where('status', 'published')->latest()->get()
            ->filter(fn ($assessment) => \App\Support\AssessmentParticipant::matchesSection($assessment, $student)) : collect(),
    ]);
})->middleware(['auth', 'verified'])->name('students.show');
Route::post('/teacher/students/{student}/assessment-requests/{retakeRequest}/approve', [AssessmentRetakeRequestController::class, 'approve'])
    ->middleware(['auth', 'verified'])
    ->name('students.assessment-requests.approve');

Route::post('/teacher/students/{student}/assessment-requests/{retakeRequest}/decline', [AssessmentRetakeRequestController::class, 'decline'])
    ->middleware(['auth', 'verified'])
    ->name('students.assessment-requests.decline');

Route::get('/teacher/reports', function () use ($submissionAverage) {
    $teacher = auth()->user();
    abort_unless($teacher?->isTeacher(), 403);

    $submissions = AssessmentSubmission::query()
        ->with(['student', 'assessment'])
        ->forTeacher($teacher)
        ->latest('submitted_at')
        ->get();

    $studentIdsWithTeacherResults = $submissions->pluck('user_id')->unique()->values();

    $students = User::query()
        ->where('role', 'student')
        ->whereIn('id', $studentIdsWithTeacherResults)
        ->orderBy('name')
        ->get()
        ->map(function (User $student) use ($submissions, $submissionAverage): User {
            $studentSubmissions = $submissions->where('user_id', $student->id);
            $student->completed_assessments_count = $studentSubmissions->count();
            $student->average_accuracy = $submissionAverage($studentSubmissions);
            $student->total_points = (int) $studentSubmissions->sum('points');
            $student->latest_submission = $studentSubmissions->sortByDesc('submitted_at')->first();

            return $student;
        });

    $reportMetrics = [
        'average_accuracy' => $submissionAverage($submissions),
        'completed_count' => $submissions->count(),
        'students_with_results' => $submissions->pluck('user_id')->unique()->count(),
    ];

    $subjectBreakdown = collect(['literacy' => 'Literacy', 'numeracy' => 'Numeracy'])
        ->map(function (string $label, string $subject) use ($submissions, $submissionAverage): array {
            $subjectSubmissions = $submissions->filter(fn ($submission): bool => ($submission->assessment?->subject ?? null) === $subject);

            return [
                'label' => $label,
                'accuracy' => $submissionAverage($subjectSubmissions),
                'count' => $subjectSubmissions->count(),
            ];
        })
        ->values();

    return view('reports.index', [
        'followUpPlans' => InterventionPlan::whereHas('submission.assessment', fn ($query) => $query->where('created_by', $teacher->id))
            ->whereHas('submission.student', fn ($query) => $query->where('role', 'student'))
            ->with(['submission.student', 'submission.assessment', 'followUpAssessment'])
            ->orderByRaw('follow_up_submission_id IS NOT NULL')
            ->orderByRaw("status = 'done'")
            ->orderByRaw('follow_up_date IS NULL')->orderBy('follow_up_date')->orderBy('id')
            ->paginate(10, ['*'], 'followups')->withQueryString(),
        'students' => $students,
        'submissions' => $submissions,
        'reportMetrics' => $reportMetrics,
        'subjectBreakdown' => $subjectBreakdown,
    ]);
})->middleware(['auth', 'verified'])->name('reports.index');

Route::get('/teacher/reports/students/{student?}', function (?User $student = null) use ($submissionAverage) {
    $teacher = auth()->user();
    abort_unless($teacher?->isTeacher(), 403);

    $reportableStudents = User::query()
        ->where('role', 'student')
        ->whereHas('assessmentSubmissions.assessment', fn ($query) => $query->where('created_by', $teacher->id));

    if ($student === null) {
        $student = (clone $reportableStudents)->orderBy('name')->first();

        if (! $student) {
            return redirect()
                ->route('reports.index')
                ->with('status', 'No answered assessment reports are available yet.');
        }
    } else {
        abort_unless($student->isStudent(), 404);
        abort_unless((clone $reportableStudents)->whereKey($student->id)->exists(), 404);
    }

    $submissions = AssessmentSubmission::query()
        ->with(['assessment', 'interventionPlan.followUpAssessment', 'interventionPlan.followUpSubmission.assessment'])
        ->forStudent($student)
        ->forTeacher($teacher)
        ->latest('submitted_at')
        ->get();

    $studentMetrics = [
        'completed_count' => $submissions->count(),
        'average_accuracy' => $submissionAverage($submissions),
        'total_points' => (int) $submissions->sum('points'),
    ];

    $subjectBreakdown = collect(['literacy' => 'Literacy', 'numeracy' => 'Numeracy'])
        ->map(function (string $label, string $subject) use ($submissions, $submissionAverage): array {
            $subjectSubmissions = $submissions->filter(fn ($submission): bool => ($submission->assessment?->subject ?? null) === $subject);

            return [
                'label' => $label,
                'accuracy' => $submissionAverage($subjectSubmissions),
                'count' => $subjectSubmissions->count(),
            ];
        })
        ->values();

    return view('reports.student', [
        'followUpAssessments' => InterventionFollowUp::availableAssessments($teacher, $student),
        'student' => $student,
        'submissions' => $submissions,
        'studentMetrics' => $studentMetrics,
        'subjectBreakdown' => $subjectBreakdown,
        'readingProgress' => StudentProgress::literacy($submissions),
        'numeracyProgress' => StudentProgress::numeracy($submissions),
    ]);
})->middleware(['auth', 'verified'])->name('reports.student');

Route::get('/teacher/assessments', [AssessmentController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('assessments.index');

Route::get('/teacher/assessment-results', [AssessmentController::class, 'results'])
    ->middleware(['auth', 'verified'])
    ->name('assessments.results');

Route::get('/teacher/assessments/create', [AssessmentController::class, 'create'])
    ->middleware(['auth', 'verified'])
    ->name('assessments.create');

Route::post('/teacher/assessments', [AssessmentController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('assessments.store');

Route::patch('/teacher/assessments/{assessment}/availability', [AssessmentController::class, 'updateAvailability'])
    ->middleware(['auth', 'verified'])
    ->name('assessments.availability');
Route::patch('/teacher/assessments/{assessment}/retries', [AssessmentController::class, 'updateRetries'])
    ->middleware(['auth', 'verified'])->name('assessments.retries');
Route::patch('/teacher/assessments/{assessment}/timing', [AssessmentController::class, 'updateTiming'])
    ->middleware(['auth', 'verified'])->name('assessments.timing');
Route::patch('/teacher/assessments/{assessment}/expiration', [AssessmentController::class, 'updateExpiration'])
    ->middleware(['auth', 'verified'])->name('assessments.expiration');

Route::get('/teacher/assessments/{assessment}', [AssessmentController::class, 'show'])
    ->middleware(['auth', 'verified'])
    ->name('assessments.show');

Route::delete('/teacher/assessments/{assessment}', [AssessmentController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('assessments.destroy');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

if (app()->environment('local')) {
    Route::get('/test-error/{code}', function (string $code) {
        abort((int) $code);
    })->whereIn('code', ['403', '404', '419', '429', '500', '503'])->name('test-error.show');
}

require __DIR__.'/auth.php';
