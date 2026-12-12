<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5A — exams, schedules and hall tickets (roadmap 6.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['academic_year_id', 'semester_id']);
            $table->index('status');
        });

        Schema::create('exam_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->foreignId('room_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('max_marks');
            $table->timestamps();
            $table->unique(['exam_id', 'subject_id']);
            $table->index(['date', 'room_id']);
        });

        Schema::create('hall_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->string('ticket_no', 40)->unique();
            $table->json('blocked_reasons')->nullable();
            $table->foreignId('override_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('override_reason', 500)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->string('verification_id', 26)->unique();
            $table->timestamps();
            $table->unique(['student_id', 'exam_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hall_tickets');
        Schema::dropIfExists('exam_schedules');
        Schema::dropIfExists('exams');
    }
};
