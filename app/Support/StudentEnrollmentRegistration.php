<?php

namespace App\Support;

use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentEnrollmentRegistration
{
    public static function normalize(mixed $number): string
    {
        return is_string($number) ? Str::upper(trim($number)) : '';
    }

    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', 'unique:users,student_number'];
    }

    public static function create(array $attributes, ?User $enrollingTeacher = null): User
    {
        return DB::transaction(function () use ($attributes, $enrollingTeacher): User {
            $number = self::normalize($attributes['student_number']);
            // Trusted staff can enter a new school record while creating an account.
            if ($enrollingTeacher) {
                StudentEnrollment::firstOrCreate(['student_number' => $number], [
                    'name' => $attributes['name'], 'section' => $attributes['section'],
                    'created_by' => $enrollingTeacher->id,
                ]);
            }
            $enrollment = StudentEnrollment::where('student_number', $number)->lockForUpdate()->first();
            if (! $enrollment || $enrollment->user_id !== null
                || $enrollment->section !== $attributes['section']
                || Str::lower(Str::squish($enrollment->name)) !== Str::lower(Str::squish($attributes['name']))) {
                throw ValidationException::withMessages([
                    'student_number' => 'The Student ID, full name and section must match an available school enrollment record. Ask your teacher to check your details.',
                ]);
            }
            $student = User::create([...$attributes, 'student_number' => $number]);
            $enrollment->update(['user_id' => $student->id]);

            return $student;
        });
    }
}
