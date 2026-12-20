<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentIdentity extends Model
{
    protected $primaryKey = 'user_id';
    public $incrementing = false;
    protected $guarded = [];
    protected $hidden = ['legal_name'];
    protected $casts = ['legal_name' => 'encrypted'];
}
