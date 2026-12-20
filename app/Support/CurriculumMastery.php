<?php

namespace App\Support;

use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\LearningCompetency;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CurriculumMastery
{
    public static function save(User $teacher, array $data, ?LearningCompetency $competency = null): LearningCompetency
    {
        return DB::transaction(function () use ($teacher, $data, $competency) {
            User::whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            if ($competency) abort_unless($competency->owner_id === $teacher->id, 403);
            $nodes = LearningCompetency::where('owner_id', $teacher->id)->get()->keyBy('id');
            $prerequisites = array_values(array_unique(array_map('intval', $data['prerequisites'] ?? [])));
            foreach ($prerequisites as $id) {
                if (! isset($nodes[$id]) || $nodes[$id]->subject !== $data['subject']) {
                    throw ValidationException::withMessages(['prerequisites' => 'Choose prerequisites that you created for the same subject.']);
                }
            }
            $nodeId = $competency?->id ?? -1;
            $graph = $nodes->map(fn ($node) => $node->prerequisites)->all();
            $graph[$nodeId] = $prerequisites;
            self::assertAcyclic($graph);
            $record = $competency ?? new LearningCompetency(['owner_id' => $teacher->id]);
            $record->fill([...$data, 'prerequisites' => $prerequisites])->save();

            return $record;
        });
    }

    public static function assertAcyclic(array $graph): void
    {
        $visiting = $visited = [];
        $visit = function ($id) use (&$visit, &$visiting, &$visited, $graph): void {
            if (isset($visiting[$id])) throw ValidationException::withMessages(['prerequisites' => 'Prerequisites must not contain a cycle or refer to the same skill.']);
            if (isset($visited[$id])) return;
            $visiting[$id] = true;
            foreach ($graph[$id] ?? [] as $parent) $visit($parent);
            unset($visiting[$id]);
            $visited[$id] = true;
        };
        foreach (array_keys($graph) as $id) $visit($id);
    }

    public static function evidence(User $student, LearningCompetency $competency): array
    {
        $candidates = [];
        $submission = AssessmentSubmission::with('assessment')->where('user_id', $student->id)
            ->whereHas('assessment', fn ($query) => $query->where('competency_id', $competency->id)->where('created_by', $competency->owner_id))
            ->whereNotNull('submitted_at')->latest('submitted_at')->latest('id')->first();
        if ($submission && AssessmentScores::isConfirmed($submission)) {
            $candidates[] = ['score' => $submission->question_count > 0 ? $submission->correct_count * 100 / $submission->question_count : AssessmentScores::percentage($submission), 'items' => (int) $submission->question_count,
                'at' => $submission->submitted_at->timestamp, 'source' => 'Assessment'];
        }
        $attempts = DB::table('learning_review_attempts as a')->join('learning_items as i', 'i.id', '=', 'a.item_id')
            ->where('a.user_id', $student->id)->where('i.competency_id', $competency->id)
            ->orderByDesc('a.id')->get(['a.item_id', 'a.correct', 'a.created_at'])->unique('item_id')->take(5);
        if ($attempts->isNotEmpty()) {
            $candidates[] = ['score' => round($attempts->avg('correct') * 100), 'items' => $attempts->count(),
                'at' => strtotime($attempts->first()->created_at), 'source' => 'Five most recent distinct practice items'];
        }
        $latest = collect($candidates)->sortByDesc('at')->first();

        return [
            'score' => $latest['score'] ?? null, 'items' => $latest['items'] ?? 0, 'source' => $latest['source'] ?? 'No evidence',
            'mastered' => $latest && $latest['items'] >= config('learning.minimum_mastery_items', 5)
                && $latest['score'] >= config('learning.mastery_percentage', 80),
        ];
    }

    public static function blockers(User $student, ?int $competencyId): array
    {
        if (! $competencyId || ! ($competency = LearningCompetency::find($competencyId))) return [];
        $nodes = LearningCompetency::where('owner_id', $competency->owner_id)->get()->keyBy('id');
        $blocked = $seen = [];
        $visit = function ($id) use (&$visit, &$blocked, &$seen, $nodes, $student): void {
            if (isset($seen[$id])) return;
            $seen[$id] = true;
            if (! isset($nodes[$id])) { $blocked[] = 'A prerequisite is unavailable'; return; }
            foreach ($nodes[$id]->prerequisites as $parent) $visit($parent);
            if (! self::evidence($student, $nodes[$id])['mastered']) $blocked[] = $nodes[$id]->title;
        };
        foreach ($competency->prerequisites as $id) $visit($id);

        return array_values(array_unique($blocked));
    }

    public static function ensureUnlocked(User $student, Assessment $assessment): void
    {
        $blocked = self::blockers($student, $assessment->competency_id);
        if ($blocked) throw ValidationException::withMessages(['mastery' => 'Complete prerequisite skills first (80% on at least five items): '.implode(', ', $blocked)]);
    }
}
