<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5B — mark sheets, marks, revisions, results, result subjects and CGPA snapshots.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mark_sheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('return_comment', 500)->nullable();
            $table->string('reopen_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'subject_id', 'division_id']);
            $table->index(['exam_id', 'status']);
        });

        Schema::create('marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mark_sheet_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->decimal('internal_marks', 5, 2)->nullable();
            $table->decimal('external_marks', 5, 2)->nullable();
            $table->boolean('is_absent')->default(false);
            $table->string('status', 20)->default('draft');
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['exam_id', 'subject_id', 'student_id']);
            $table->index(['student_id', 'exam_id']);
        });

        Schema::create('mark_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mark_id')->constrained()->restrictOnDelete();
            $table->json('old_values');
            $table->json('new_values');
            $table->string('reason', 500);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->decimal('total_marks', 7, 2);
            $table->unsignedInteger('max_marks');
            $table->decimal('percentage', 5, 2);
            $table->decimal('sgpa', 4, 2)->nullable();
            $table->string('result_status', 20);
            $table->unsignedSmallInteger('backlog_count')->default(0);
            $table->timestamp('computed_at');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('revised_at')->nullable();
            $table->string('withheld_reason', 500)->nullable();
            $table->string('verification_id', 26)->unique();
            $table->timestamps();
            $table->unique(['student_id', 'semester_id', 'exam_id']);
            $table->index(['exam_id', 'result_status']);
            $table->index(['student_id', 'semester_id', 'published_at']);
        });

        Schema::create('result_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('result_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->decimal('internal', 5, 2)->nullable();
            $table->decimal('external', 5, 2)->nullable();
            $table->decimal('total', 6, 2);
            $table->unsignedSmallInteger('max_total');
            $table->string('grade', 5);
            $table->decimal('grade_point', 4, 2);
            $table->unsignedSmallInteger('credits');
            $table->unsignedSmallInteger('credits_earned');
            $table->boolean('is_pass');
            $table->boolean('is_absent')->default(false);
            $table->unsignedTinyInteger('attempt_no')->default(1);
            $table->timestamps();
            $table->unique(['result_id', 'subject_id']);
        });

        Schema::create('cgpa_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->decimal('cgpa', 4, 2)->nullable();
            $table->unsignedSmallInteger('total_credits');
            $table->unsignedSmallInteger('earned_credits');
            $table->timestamps();
            $table->unique(['student_id', 'semester_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cgpa_snapshots');
        Schema::dropIfExists('result_subjects');
        Schema::dropIfExists('results');
        Schema::dropIfExists('mark_revisions');
        Schema::dropIfExists('marks');
        Schema::dropIfExists('mark_sheets');
    }
};
