<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningReview extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['due_at' => 'datetime', 'reviewed_at' => 'datetime', 'last_correct' => 'boolean', 'easiness' => 'float', 'version' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(LearningItem::class, 'item_id');
    }
}
