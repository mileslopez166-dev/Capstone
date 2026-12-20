<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_identities', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->text('legal_name');
            $table->timestamps();
        });
        Schema::table('student_enrollments', fn (Blueprint $table) => $table->text('protected_name')->nullable());
        Schema::create('learning_competencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('code', 80);
            $table->string('title');
            $table->string('subject', 20);
            $table->json('prerequisites');
            $table->text('source_reference')->nullable();
            $table->timestamps();
            $table->unique(['owner_id', 'code']);
        });
        Schema::table('assessments', fn (Blueprint $table) => $table->foreignId('competency_id')->nullable()->constrained('learning_competencies')->nullOnDelete());
        Schema::create('learning_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assessment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('competency_id')->nullable()->constrained('learning_competencies')->nullOnDelete();
            $table->string('item_key', 64)->unique();
            $table->string('subject', 20);
            $table->json('question');
            $table->double('difficulty')->default(0);
            $table->string('difficulty_source', 40)->default('provisional_band');
            $table->timestamps();
        });
        Schema::create('learning_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('learning_items')->cascadeOnDelete();
            $table->timestamp('due_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedInteger('repetitions')->default(0);
            $table->unsignedInteger('interval_days')->default(0);
            $table->double('easiness')->default(2.5);
            $table->unsignedInteger('version')->default(0);
            $table->boolean('last_correct')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'item_id']);
            $table->index(['user_id', 'due_at']);
        });
        Schema::create('learning_review_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('learning_items')->cascadeOnDelete();
            $table->foreignId('review_id')->constrained('learning_reviews')->cascadeOnDelete();
            $table->uuid('attempt_key')->unique();
            $table->boolean('correct');
            $table->string('answer', 10);
            $table->double('theta_before');
            $table->double('theta_after');
            $table->double('difficulty');
            $table->string('difficulty_source', 40);
            $table->unsignedInteger('interval_days');
            $table->timestamp('next_due_at');
            $table->timestamps();
        });
        Schema::create('learning_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submission_id')->constrained('assessment_submissions')->cascadeOnDelete();
            $table->unsignedInteger('points');
            $table->double('multiplier');
            $table->date('earned_on');
            $table->timestamps();
            $table->unique(['user_id', 'assessment_id']);
        });
        Schema::create('learning_calibrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject', 20);
            $table->json('evidence');
            $table->timestamps();
        });

        // Keep the identity crosswalk encrypted; retain account IDs, passwords,
        // results and school-issued Student IDs. This migration can restore names.
        DB::table('users')->where('role', 'student')->orderBy('id')->chunkById(100, function ($students): void {
            foreach ($students as $student) {
                DB::table('student_identities')->insert([
                    'user_id' => $student->id, 'legal_name' => Crypt::encryptString($student->name),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('users')->where('id', $student->id)->update([
                    'name' => 'Learner '.($student->student_number ?: 'P'.str_pad((string) $student->id, 5, '0', STR_PAD_LEFT)),
                ]);
            }
        });
        DB::table('student_enrollments')->orderBy('id')->chunkById(100, function ($records): void {
            foreach ($records as $record) {
                DB::table('student_enrollments')->where('id', $record->id)->update([
                    'protected_name' => Crypt::encryptString($record->name), 'name' => 'School record',
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('student_identities')->orderBy('user_id')->chunkById(100, function ($records): void {
            foreach ($records as $record) {
                DB::table('users')->where('id', $record->user_id)->update(['name' => Crypt::decryptString($record->legal_name)]);
            }
        }, 'user_id');
        DB::table('student_enrollments')->whereNotNull('protected_name')->orderBy('id')->chunkById(100, function ($records): void {
            foreach ($records as $record) {
                DB::table('student_enrollments')->where('id', $record->id)->update(['name' => Crypt::decryptString($record->protected_name)]);
            }
        });
        Schema::table('student_enrollments', fn (Blueprint $table) => $table->dropColumn('protected_name'));
        Schema::dropIfExists('student_identities');
        Schema::dropIfExists('learning_calibrations');
        Schema::dropIfExists('learning_rewards');
        Schema::dropIfExists('learning_review_attempts');
        Schema::dropIfExists('learning_reviews');
        Schema::dropIfExists('learning_items');
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('competency_id');
        });
        Schema::dropIfExists('learning_competencies');
    }
};
