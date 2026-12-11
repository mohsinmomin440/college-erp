<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (roadmap 6.5): weekly timetable, attendance sessions/records with
 * post-lock overrides, student leave, and the alert log that stops repeat
 * shortage alerts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1 = Monday … 6 = Saturday
            $table->foreignId('period_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_allocation_id')->constrained()->restrictOnDelete();
            // Copied from the allocation so the database can refuse a double-booked faculty.
            $table->foreignId('faculty_id')->constrained('faculties')->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            // Final safety net (roadmap 6.5); entries for the same slot with different
            // effective_from dates (a mid-year change) are told apart by TimetableService.
            $table->unique(['academic_year_id', 'day_of_week', 'period_id', 'faculty_id', 'effective_from'], 'timetable_faculty_slot_unique');
            $table->unique(['academic_year_id', 'day_of_week', 'period_id', 'room_id', 'effective_from'], 'timetable_room_slot_unique');
            $table->index(['division_id', 'day_of_week']);
        });

        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timetable_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subject_allocation_id')->constrained()->restrictOnDelete();
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('batch_key')->storedAs('IFNULL(batch_id, 0)');
            $table->date('date');
            $table->foreignId('period_id')->constrained()->restrictOnDelete();
            $table->foreignId('marked_by')->constrained('faculties')->restrictOnDelete();
            $table->string('status', 10)->default('open');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->boolean('is_extra')->default(false);
            $table->string('topic', 255)->nullable();
            $table->timestamps();

            $table->unique(['subject_allocation_id', 'division_id', 'batch_key', 'date', 'period_id'], 'attendance_sessions_unique');
            $table->index(['date', 'division_id']);
            $table->index(['marked_by', 'date']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('status', 10);
            $table->string('remarks', 255)->nullable();
            $table->boolean('via_qr')->default(false);
            $table->timestamps();

            $table->unique(['session_id', 'student_id']);
            $table->index(['student_id', 'session_id']);
        });

        Schema::create('attendance_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->string('old_status', 10);
            $table->string('new_status', 10);
            $table->string('reason', 500);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete(); // null = system (approved leave)
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('type', 20);
            $table->text('reason');
            $table->foreignId('attachment_id')->nullable()->constrained('uploads')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_remarks', 500)->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status', 'from_date']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('attendance_alert_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('percent', 5, 2);
            $table->timestamp('sent_at');
            $table->string('channel', 30);
            $table->index(['student_id', 'subject_id', 'sent_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('attendance_alert_logs');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('attendance_overrides');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_sessions');
        Schema::dropIfExists('timetable_entries');
    }
};
