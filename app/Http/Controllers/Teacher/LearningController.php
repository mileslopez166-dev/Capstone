<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\LearningCompetency;
use App\Models\LearningItem;
use App\Models\User;
use App\Support\CurriculumMastery;
use App\Support\LearningPractice;
use App\Support\PhilIri;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LearningController extends Controller
{
    private function teacher(Request $request): User
    {
        abort_unless($request->user()?->isTeacher() && $request->user()->isApproved(), 403);
        return $request->user();
    }

    public function index(Request $request)
    {
        $teacher = $this->teacher($request);
        $students = User::where('role', 'student')->where('approval_status', 'approved')->where('section', $teacher->section)->get();
        $competencies = LearningCompetency::where('owner_id', $teacher->id)->orderBy('subject')->orderBy('id')->get();
        $summary = $competencies->map(function ($skill) use ($students) {
            $evidence = $students->map(fn ($student) => CurriculumMastery::evidence($student, $skill));
            return ['skill' => $skill, 'mastered' => $evidence->where('mastered', true)->count(),
                'assessed' => $evidence->whereNotNull('score')->count(), 'average' => $evidence->whereNotNull('score')->avg('score')];
        });
        $oral = AssessmentSubmission::with('assessment', 'student')->forTeacher($teacher)->whereNotNull('submitted_at')
            ->whereHas('assessment', fn ($query) => $query->where('assessment_type', 'oral_reading'))
            ->latest('submitted_at')->latest('id')->get()->unique(fn ($submission) => $submission->assessment_id.':'.$submission->user_id)
            ->map(function ($submission) {
                $result = PhilIri::forSubmission($submission);
                if (empty($result['reviewed_at']) || (int) ($result['reviewed_by'] ?? 0) !== (int) $submission->assessment->created_by) return null;
                return ['student' => $submission->student?->name ?? 'Archived learner', 'assessment' => $submission->assessment->title,
                    'words' => $result['word_count'], 'miscues' => $result['miscues'], 'level' => $result['word_reading_level'],
                    'wcpm' => $result['correct_words_per_minute'] ?? null, 'miscue_percent' => $result['miscue_percent'] ?? null];
            })->filter();

        return view('learning.teacher', [
            'competencies' => $competencies, 'summary' => $summary, 'oral' => $oral, 'students' => $students,
            'assessments' => Assessment::where('created_by', $teacher->id)->latest()->get(),
            'items' => LearningItem::where('owner_id', $teacher->id)->latest()->paginate(15),
            'traces' => DB::table('learning_review_attempts as a')->join('learning_items as i', 'i.id', '=', 'a.item_id')
                ->join('users as u', 'u.id', '=', 'a.user_id')->where('i.owner_id', $teacher->id)->orderByDesc('a.id')->limit(20)
                ->get(['u.name', 'i.subject', 'a.correct', 'a.theta_before', 'a.theta_after', 'a.difficulty', 'a.difficulty_source', 'a.next_due_at']),
            'calibrations' => DB::table('learning_calibrations')->where('owner_id', $teacher->id)->latest('id')->limit(4)->get(),
        ]);
    }

    public function competency(Request $request, ?LearningCompetency $competency = null)
    {
        $teacher = $this->teacher($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', Rule::unique('learning_competencies')->where('owner_id', $teacher->id)->ignore($competency?->id)],
            'title' => 'required|string|max:255', 'subject' => 'required|in:literacy,numeracy',
            'source_reference' => 'nullable|string|max:2000', 'prerequisites' => 'nullable|array|max:30', 'prerequisites.*' => 'integer',
        ]);
        if ($competency) $data['subject'] = $competency->subject; // Linked items and dependants keep their subject.
        CurriculumMastery::save($teacher, $data, $competency);
        return back()->with('practice_status', 'Competency path saved. Formal curriculum endorsement remains separate.');
    }

    public function map(Request $request, Assessment $assessment)
    {
        $teacher = $this->teacher($request);
        abort_unless($assessment->created_by === $teacher->id, 404);
        $data = $request->validate(['competency_id' => ['nullable', Rule::exists('learning_competencies', 'id')
            ->where('owner_id', $teacher->id)->where('subject', $assessment->subject)]]);
        $assessment->update(['competency_id' => $data['competency_id']]);
        LearningItem::where('assessment_id', $assessment->id)->where('owner_id', $teacher->id)->update(['competency_id' => $data['competency_id']]);
        return back()->with('practice_status', 'Assessment linked to the selected skill. Prerequisites apply to student starts.');
    }

    public function item(Request $request)
    {
        $teacher = $this->teacher($request);
        $data = $request->validate([
            'subject' => 'required|in:literacy,numeracy', 'question' => 'required|string|max:1000', 'passage' => 'nullable|string|max:10000',
            'answers' => 'required|array:A,B,C,D', 'answers.A' => 'required|string|max:255', 'answers.B' => 'required|string|max:255',
            'answers.C' => 'required|string|max:255', 'answers.D' => 'required|string|max:255', 'correct_answer' => 'required|in:A,B,C,D',
            'difficulty' => 'required|in:-1,0,1', 'competency_id' => 'nullable|integer',
        ]);
        if (! empty($data['competency_id'])) abort_unless(LearningCompetency::whereKey($data['competency_id'])
            ->where('owner_id', $teacher->id)->where('subject', $data['subject'])->exists(), 422);
        LearningItem::create([
            'owner_id' => $teacher->id, 'item_key' => hash('sha256', Str::uuid()), 'subject' => $data['subject'],
            'competency_id' => $data['competency_id'] ?? null, 'difficulty' => $data['difficulty'],
            'question' => array_intersect_key($data, array_flip(['question', 'passage', 'answers', 'correct_answer'])),
        ]);
        return back()->with('practice_status', 'Practice item added for your section. Difficulty is a provisional author setting.');
    }

    public function calibrate(Request $request)
    {
        $teacher = $this->teacher($request);
        $data = $request->validate(['subject' => 'required|in:literacy,numeracy']);
        $result = LearningPractice::calibrate($teacher, $data['subject']);
        return back()->with('practice_status', $result['status'] === 'locally_estimated'
            ? 'Local Rasch estimates saved. These require item-fit and external validation before diagnostic claims.'
            : 'Not enough real responses: need 20 learners and five items with at least ten learners per item.');
    }
}
