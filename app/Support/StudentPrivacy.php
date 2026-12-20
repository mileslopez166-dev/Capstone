<?php

namespace App\Support;

use App\Models\StudentEnrollment;
use App\Models\StudentIdentity;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class StudentPrivacy
{
    public static function label(User $student): string
    {
        return 'Learner '.($student->student_number ?: 'P'.str_pad((string) $student->id, 5, '0', STR_PAD_LEFT));
    }

    public static function capture(User $student): void
    {
        if (! $student->isStudent() || ! Schema::hasTable('student_identities')) {
            return;
        }
        $identity = StudentIdentity::find($student->id);
        if (! $student->student_number && ! $identity) {
            return; // Legacy accounts are migrated through the controlled migration above.
        }
        $incoming = (string) $student->getAttributes()['name'];
        $label = self::label($student);
        if ($incoming !== $label && (! $identity || ! str_starts_with($incoming, 'Learner '))) {
            StudentIdentity::updateOrCreate(['user_id' => $student->id], ['legal_name' => $incoming]);
        }
        if ($incoming !== $label) {
            $student->forceFill(['name' => $label])->saveQuietly();
        }
    }

    public static function schoolName(User $student, User $staff): string
    {
        if (! $staff->isApproved() || (! $staff->isAdmin() && ! ($staff->isTeacher() && $staff->section === $student->section))) {
            return self::label($student);
        }

        return StudentIdentity::find($student->id)?->legal_name
            ?? StudentEnrollment::where('user_id', $student->id)->first()?->name
            ?? $student->name;
    }
}
