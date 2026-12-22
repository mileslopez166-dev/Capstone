<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningItem extends Model
{
    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
    protected $guarded = ['id'];
    protected $hidden = ['question'];
    protected $casts = ['question' => 'array', 'difficulty' => 'float'];
}
