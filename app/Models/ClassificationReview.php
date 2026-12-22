<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassificationReview extends Model
{
    protected $fillable = ['assessment_submission_id', 'reviewed_by', 'request_key', 'action', 'reason',
        'source_revision', 'context_signature', 'before_state', 'after_state'];

    protected $casts = ['before_state' => 'array', 'after_state' => 'array', 'source_revision' => 'integer'];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(AssessmentSubmission::class, 'assessment_submission_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
