<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

class StudentEnrollment extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['name', 'protected_name'];

    public function getNameAttribute($value): string
    {
        return isset($this->attributes['protected_name'])
            ? Crypt::decryptString($this->attributes['protected_name']) : (string) $value;
    }

    public function setNameAttribute($value): void
    {
        if (Schema::hasColumn('student_enrollments', 'protected_name')) {
            $this->attributes['protected_name'] = Crypt::encryptString((string) $value);
            $this->attributes['name'] = 'School record';
        } else {
            $this->attributes['name'] = $value;
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
