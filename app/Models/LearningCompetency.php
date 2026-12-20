<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningCompetency extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['prerequisites' => 'array'];
}
