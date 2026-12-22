<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MLPrediction extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $attributes = ['source_revision' => 0];

    protected $table = 'ml_predictions';

    protected $fillable = [
        'assessment_submission_id',
        'student_id',
        'model_name',
        'prediction',
        'confidence_score',
        'model_evaluation',
        'input_data',
        'recommendation',
        'source_revision', 'recorded_at', 'invalidated_at', 'invalidation_reason',
    ];

    protected $casts = [
        'confidence_score' => 'float',
        'model_evaluation' => 'array',
        'input_data' => 'array',
        'source_revision' => 'integer',
        'recorded_at' => 'datetime',
        'invalidated_at' => 'datetime',
    ];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(AssessmentSubmission::class, 'assessment_submission_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $prediction): void {
            $prediction->recorded_at ??= now();
        });
    }

    public function isCurrentFor(AssessmentSubmission $submission): bool
    {
        return $this->invalidated_at === null && $this->source_revision !== null
            && $this->source_revision === (int) $submission->classification_revision;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
