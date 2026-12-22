<?php

declare(strict_types=1);

// Dedicated synthetic fixtures. Never connects to an application or learner database.
use App\Models\Assessment;
use App\Models\AssessmentProgress;
use App\Models\AssessmentSubmission;
use App\Models\LearningItem;
use App\Models\MLPrediction;
use App\Models\User;
use App\Support\NumeracyWorksheets;
use App\Support\StudentLeaderboard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$action = $argv[1] ?? 'snapshot';
$stateFile = $root.'/storage/app/classification-recovery-runtime.json';
if ($action === 'cleanup') {
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/classification-recovery-fixture.php').' cleanup', $code);
    exit($code);
}
if ($action === 'setup') {
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/classification-recovery-fixture.php').' setup', $code);
    if ($code !== 0) exit($code);
}
$runtime = json_decode(file_get_contents($stateFile), true, flags: JSON_THROW_ON_ERROR);
foreach ($runtime['environment'] as $key => $value) {
    putenv($key.'='.$value); $_ENV[$key] = $_SERVER[$key] = $value;
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || ! preg_match('/^pgaals_evidence_[0-9_]+[a-f0-9]+_testing$/', DB::connection()->getDatabaseName())
    || (int) config('database.connections.mysql.port') !== 33307) {
    throw new RuntimeException('Extended verification requires the dedicated synthetic MySQL instance.');
}
if ($action === 'setup') {
    $teacher = User::findOrFail($runtime['teacher']['id']);
    $student = User::findOrFail($runtime['student']['id']);
    $secret = 'Synthetic-only-'.bin2hex(random_bytes(16));
    $rewardStudent = User::create(['name' => 'Controlled Reward Test Learner', 'student_number' => 'QA-REWARDS-001',
        'email' => 'rewards@evidence.example.invalid', 'role' => 'student', 'section' => 'Magalang',
        'approval_status' => 'approved', 'approved_at' => now(), 'email_verified_at' => now(), 'password' => $secret]);
    $runtime['actors'] = ['student' => $runtime['student'], 'rewards' => ['id' => $rewardStudent->id,
        'email' => $rewardStudent->email, 'password' => $secret], 'teacher' => $runtime['teacher']];
    $question = fn ($text, $level = 'instructional') => ['question' => $text,
        'answers' => ['A' => 'Correct sample answer', 'B' => 'Sample B', 'C' => 'Sample C', 'D' => 'Sample D'],
        'correct_answer' => 'A', 'difficulty' => $level];
    $make = fn ($label, $extra = []) => Assessment::create(array_merge(['created_by' => $teacher->id,
        'title' => '[TEST] '.$label, 'subject' => 'literacy', 'assessment_type' => 'silent_reading',
        'quiz_type' => 'flashcards', 'delivery_method' => 'manual', 'target_section' => 'all', 'status' => 'published',
        'retry_limit' => 0, 'question_time_limit_seconds' => 120, 'story_title' => '[TEST] Sample passage',
        'story_description' => 'This short sample passage belongs only to a controlled software test.',
        'manual_questions' => array_map(fn ($i) => $question('QA question '.$i), range(1, 6))], $extra));
    $bank = [];
    foreach (['frustration', 'instructional', 'independent'] as $level) foreach (range(1, 5) as $i) $bank[] = $question('QA bank '.$level.' '.$i, $level);
    $adaptive = $make('Adaptive Q3 eighteen-second recovery', ['question_selection' => 'automatic', 'question_time_limit_seconds' => 60, 'manual_questions' => $bank]);
    $progress = AssessmentProgress::forAttempt($adaptive, $student, 1);
    // A controlled frozen bank reproduces the earlier nonsequential Q1 -> Q3 case.
    $progress->forceFill(['question_snapshot' => [$question('QA Q1 moderate', 'instructional'), $question('QA Q2 easier', 'frustration'), $question('QA Q3 challenging', 'independent')],
        'selection_context' => ['mode' => 'automatic', 'version' => 'controlled-recovery-case', 'question_flow' => 'realtime_difficulty', 'adaptation_rule' => 'correct_harder_incorrect_easier']])->save();
    $runtime['assessments']['adaptive_resume'] = $adaptive->id;
    foreach (['num_offline', 'num_lost', 'num_concurrent'] as $key) {
        $runtime['assessments'][$key] = $make($key, ['subject' => 'numeracy', 'assessment_type' => 'worksheet',
            'quiz_type' => 'worksheet', 'worksheet_number' => 1, 'worksheet_total' => 20, 'manual_questions' => [],
            'leaderboard_enabled' => $key !== 'num_offline'])->id;
    }
    $runtime['assessments']['reward_retry'] = $make('Reward retry and login checks', ['leaderboard_enabled' => true])->id;
    foreach (['literacy_agree' => ['literacy', 5, 'Independent'], 'numeracy_agree' => ['numeracy', 4, 'Proficient'],
        'numeracy_disagree' => ['numeracy', 1, 'Advanced']] as $key => [$subject, $correct, $prediction]) {
        $assessment = $make($key, ['subject' => $subject, 'assessment_type' => $subject === 'numeracy' ? 'worksheet' : 'silent_reading']);
        $submission = AssessmentSubmission::create(['assessment_id' => $assessment->id, 'user_id' => $student->id,
            'attempt_number' => 1, 'answers' => array_fill(0, 5, 'A'), 'question_snapshot' => array_slice($assessment->manual_questions, 0, 5),
            'correct_count' => $correct, 'question_count' => 5, 'points' => $correct * 50, 'possible_points' => 250, 'submitted_at' => now()]);
        MLPrediction::create(['assessment_submission_id' => $submission->id, 'student_id' => $student->id,
            'model_name' => 'controlled_browser_fixture', 'prediction' => $prediction, 'confidence_score' => .91,
            'input_data' => [], 'source_revision' => 0]);
        $runtime['submissions'][$key] = $submission->id;
    }
    foreach (['literacy', 'numeracy'] as $subject) {
        LearningItem::create(['owner_id' => $teacher->id, 'item_key' => hash('sha256', 'remaining-recommendation-'.$subject),
            'subject' => $subject, 'question' => $question('QA practice '.$subject) + ['passage' => 'Controlled practice narration. Read this short sample with the learner.'],
            'difficulty' => 0, 'difficulty_source' => 'provisional_band']);
    }
    file_put_contents($stateFile, json_encode($runtime, JSON_PRETTY_PRINT));
    echo "Extended synthetic fixtures created. Credentials remain in ignored local storage.\n";
    exit;
}
$key = (string) ($argv[2] ?? '');
$actor = (string) ($argv[3] ?? 'student');
if (! isset($runtime['assessments'][$key], $runtime['actors'][$actor])) throw new RuntimeException('Unknown synthetic test case.');
$assessment = Assessment::findOrFail($runtime['assessments'][$key]);
$student = User::findOrFail($runtime['actors'][$actor]['id']);
if ($action === 'payload') {
    $progress = AssessmentProgress::forAttempt($assessment, $student, 1);
    if ($assessment->worksheet_number) {
        $worksheet = NumeracyWorksheets::find($assessment->worksheet_number);
        $pages = array_map(fn () => ['text' => '', 'strokes' => [], 'responses' => []], $worksheet['pages']);
        foreach ($worksheet['pages'] as $i => $page) foreach ($page['responses'] as $responseKey => $definition) {
            $game = $definition['game'];
            $answer = match ($game['type']) {
                'archer' => ['divisors' => array_values(array_filter($game['options'], fn ($v) => $game['number'] % (int) $v === 0))],
                'rocket' => array_filter(['choice' => $game['number'] % $game['divisor'] === 0 ? 'Yes' : 'No',
                    'reason' => in_array('reason', array_column($definition['fields'], 'key'), true) ? 'Checked the sample divisibility rule.' : null], fn ($v) => $v !== null),
                'puzzle' => ['digit' => collect(range(0, 9))->first(fn ($digit) => ! ($digit === 0 && str_starts_with($game['pattern'], '_') && strlen($game['pattern']) > 1)
                    && (int) str_replace('_', (string) $digit, $game['pattern']) % $game['divisor'] === 0)],
            };
            $pages[$i]['responses'][$responseKey] = array_map(fn ($v) => is_int($v) ? (string) $v : $v, $answer);
        }
        echo json_encode(['attempt_key' => $progress->attempt_key, 'revision' => 100, 'page' => count($pages)-1, 'step' => 'answer', 'pages' => $pages]);
    } else {
        echo json_encode(['attempt_key' => $progress->attempt_key, 'revision' => 100, 'answers' => array_fill(0, 6, 'A'),
            'state' => ['answers' => array_fill(0, 6, 'A'), 'phase' => 'finished', 'reading_seconds' => 3, 'timer_status' => 'finished']]);
    }
    exit;
}
if ($action !== 'snapshot') throw new RuntimeException('Unsupported operation.');
$submissions = AssessmentSubmission::where('assessment_id', $assessment->id)->where('user_id', $student->id)->get();
$coins = DB::table('practice_coin_transactions')->whereIn('assessment_submission_id', $submissions->pluck('id'))->get();
$progress = AssessmentProgress::where('assessment_id', $assessment->id)->where('user_id', $student->id)->latest('id')->first();
$rank = StudentLeaderboard::entries()->firstWhere('student.id', $student->id)['rank'] ?? null;
$achievements = DB::table('learning_rewards')->where('user_id', $student->id)->get();
echo json_encode(['case' => $key, 'actor' => $actor, 'progress_rows' => AssessmentProgress::where('assessment_id', $assessment->id)->where('user_id', $student->id)->count(),
    'result_rows' => $submissions->count(), 'result_ids' => $submissions->pluck('id'), 'assessment_exp' => (int) $submissions->sum('points'),
    'total_exp' => (int) AssessmentSubmission::where('user_id', $student->id)->sum('points'),
    'reward_rows' => $coins->count(), 'reward_coins' => (int) $coins->sum('amount'), 'wallet' => $student->practiceCoinBalance(), 'rank' => $rank,
    'achievement_rows' => $achievements->count(), 'achievement_points' => (int) $achievements->sum('points'),
    'worksheet_attempt_rows' => DB::table('worksheet_attempts')->where('assessment_id', $assessment->id)->where('user_id', $student->id)->count(),
    'progress' => $progress ? ['attempt_number' => $progress->attempt_number, 'revision' => $progress->revision,
        'submission_id' => $progress->submission_id, 'state' => $progress->state] : null], JSON_THROW_ON_ERROR);
