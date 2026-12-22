<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_submissions', function (Blueprint $table) {
            $table->unsignedInteger('classification_revision')->default(0);
        });
        Schema::table('ml_predictions', function (Blueprint $table) {
            $table->unsignedInteger('source_revision')->nullable();
            $table->timestamp('recorded_at', 6)->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->string('invalidation_reason')->nullable();
        });
        // Historical predictions have no verified input revision. Preserve them as history.
        DB::table('ml_predictions')->update([
            'invalidated_at' => now(),
            'invalidation_reason' => 'Saved before review tracking; refresh to verify the current assessment inputs.',
        ]);
        Schema::create('classification_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_key')->nullable()->unique();
            $table->string('action', 40);
            $table->text('reason');
            $table->unsignedInteger('source_revision');
            $table->string('context_signature', 64);
            $table->json('before_state');
            $table->json('after_state');
            $table->timestamps();
            $table->index(['assessment_submission_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classification_reviews');
        Schema::table('ml_predictions', fn (Blueprint $table) => $table->dropColumn([
            'source_revision', 'recorded_at', 'invalidated_at', 'invalidation_reason',
        ]));
        Schema::table('assessment_submissions', fn (Blueprint $table) => $table->dropColumn('classification_revision'));
    }
};
