<?php

namespace App\Models;

use App\Support\AssessmentScores;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentSubmission extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::created(fn (self $submission) => \App\Support\InterventionFollowUp::recordSubmission($submission));
    }

    protected $fillable = [
        'assessment_id',
        'user_id',
        'attempt_number',
        'answers',
        'question_snapshot',
        'selection_context',
        'correct_count',
        'question_count',
        'points',
        'possible_points',
        'phil_iri',
        'classification_revision',
        'submitted_at',
    ];

    protected $casts = [
        'answers' => 'array',
        'question_snapshot' => 'array',
        'selection_context' => 'array',
        'phil_iri' => 'array',
        'submitted_at' => 'datetime',
        'classification_revision' => 'integer',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /**
     * Limit result records to assessments created by one teacher.
     *
     * A submission is identified by the assessment creator (through the
     * assessment), assessment_id, and user_id. Keeping this scope on the
     * result model prevents advisory-section membership from becoming an
     * accidental authorization rule.
     */
    public function scopeForTeacher(Builder $query, User|int $teacher): Builder
    {
        $teacherId = $teacher instanceof User ? $teacher->getKey() : $teacher;

        return $query->whereHas('assessment', fn (Builder $assessmentQuery) =>
            $assessmentQuery->where('created_by', $teacherId));
    }

    public function scopeForStudent(Builder $query, User|int $student): Builder
    {
        $studentId = $student instanceof User ? $student->getKey() : $student;

        return $query->where('user_id', $studentId);
    }

    protected $hidden = ['question_snapshot', 'selection_context'];

    public function questionsForReview(): array
    {
        return $this->question_snapshot ?? $this->assessment?->manual_questions ?? [];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function coinReward(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PracticeCoinTransaction::class);
    }

    public function interventionPlan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(InterventionPlan::class);
    }

    public function mlPrediction(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MLPrediction::class)->orderByDesc('recorded_at')->orderByDesc('id');
    }

    public function classificationReviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClassificationReview::class);
    }

    public function latestClassificationReview(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ClassificationReview::class)->where('action', 'reviewed')->latest('id');
    }

    public function worksheetAttempt(): \Illuminate\Database\Eloquent\Relations\HasOneThrough
    {
        return $this->hasOneThrough(WorksheetAttempt::class, AssessmentProgress::class, 'submission_id', 'progress_id', 'id', 'id');
    }

    public function scorePercentage(): ?int
    {
        return AssessmentScores::percentage($this);
    }
}
