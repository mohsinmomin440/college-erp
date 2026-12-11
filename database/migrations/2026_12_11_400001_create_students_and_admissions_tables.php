<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roadmap 6.3 / 6.4: admissions, admission documents, students, enrollment
 * history, batch membership; plus the guardian_student → students FK that
 * Phase 1A left out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->string('application_no', 30)->unique();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            // Applicant
            $table->string('name');
            $table->string('email');
            $table->string('phone', 20);
            $table->date('dob');
            $table->string('gender', 10);
            $table->string('category', 10);
            $table->string('blood_group', 5)->nullable();
            $table->string('address_line');
            $table->string('city', 100);
            $table->string('state', 100);
            $table->string('pincode', 10);
            $table->string('previous_school')->nullable();
            $table->decimal('previous_marks', 5, 2);
            // Guardian
            $table->string('guardian_name');
            $table->string('guardian_relation', 20);
            $table->string('guardian_phone', 20);
            $table->string('guardian_email')->nullable();
            $table->string('guardian_occupation', 100)->nullable();
            // Workflow
            $table->string('status', 20)->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('student_id')->nullable()->unique(); // FK added below
            $table->string('submitted_ip', 45)->nullable();
            $table->timestamps();
            $table->index(['academic_year_id', 'course_id', 'status']);
            $table->index('email');
            $table->index('phone');
        });

        Schema::create('admission_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->foreignId('upload_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('remarks')->nullable();
            $table->timestamps();
            $table->unique(['admission_id', 'type']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('enrollment_no', 30)->unique();
            $table->foreignId('admission_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('current_semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('division_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete(); // admission year
            $table->string('phone', 20)->nullable();
            $table->date('dob');
            $table->string('gender', 10);
            $table->string('category', 10)->index();
            $table->string('blood_group', 5)->nullable();
            $table->string('address_line');
            $table->string('city', 100);
            $table->string('state', 100);
            $table->string('pincode', 10);
            $table->foreignId('photo_upload_id')->nullable()->constrained('uploads')->nullOnDelete();
            $table->string('status', 20);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['division_id', 'status']);
            $table->index(['course_id', 'status']);
        });

        Schema::table('admissions', function (Blueprint $table) {
            $table->foreign('student_id')->references('id')->on('students')->restrictOnDelete();
        });

        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->timestamps();
            $table->unique(['student_id', 'academic_year_id', 'semester_id'], 'student_enrollments_unique');
            $table->index(['division_id', 'status']);
        });

        Schema::create('student_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['batch_id', 'student_id']);
        });

        Schema::table('guardian_student', function (Blueprint $table) {
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('guardian_student', fn (Blueprint $table) => $table->dropForeign(['student_id']));
        Schema::table('admissions', fn (Blueprint $table) => $table->dropForeign(['student_id']));
        Schema::dropIfExists('student_batches');
        Schema::dropIfExists('student_enrollments');
        Schema::dropIfExists('students');
        Schema::dropIfExists('admission_documents');
        Schema::dropIfExists('admissions');
    }
};
