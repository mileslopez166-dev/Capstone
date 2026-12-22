<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('student_number', 40)->nullable()->unique();
        });
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('student_number', 40)->unique();
            $table->string('name');
            $table->string('section');
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('assessments', function (Blueprint $table) {
            $table->boolean('leaderboard_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('assessments', fn (Blueprint $table) => $table->dropColumn('leaderboard_enabled'));
        Schema::dropIfExists('student_enrollments');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['student_number']);
            $table->dropColumn('student_number');
        });
    }
};
