<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roadmap 6.2: academic years, courses, semesters, subjects, divisions, batches,
 * subject allocations. History-bearing references use restrict; only pure
 * children (a course's semesters, a division's batches) cascade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('name', 20)->unique();
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_current')->default(false);
            // 1 for the current year, NULL otherwise: the unique index allows only one current year.
            $table->boolean('current_marker')->nullable()->storedAs('IF(is_current, 1, NULL)')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('code', 20)->unique();
            $table->unsignedTinyInteger('duration_years');
            $table->unsignedTinyInteger('total_semesters');
            $table->unsignedSmallInteger('credits_required')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->string('name', 50);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['course_id', 'number']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('type', 20)->index();
            $table->unsignedTinyInteger('credits');
            $table->unsignedSmallInteger('internal_max');
            $table->unsignedSmallInteger('external_max');
            $table->unsignedSmallInteger('internal_pass');
            $table->unsignedSmallInteger('external_pass');
            $table->unsignedSmallInteger('total_pass');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('divisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->string('name', 20);
            $table->unsignedSmallInteger('capacity');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['semester_id', 'academic_year_id', 'name']);
            $table->index(['academic_year_id', 'course_id']);
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('division_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['division_id', 'name']);
        });

        Schema::create('subject_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('faculty_id')->constrained('faculties')->restrictOnDelete();
            // MySQL treats NULLs as distinct in unique indexes, so the whole-division
            // allocation (batch_id NULL) is keyed as 0 to stay unique.
            $table->unsignedBigInteger('batch_key')->storedAs('IFNULL(batch_id, 0)');
            $table->timestamps();
            $table->unique(['academic_year_id', 'subject_id', 'division_id', 'batch_key'], 'subject_allocations_unique');
            $table->index(['faculty_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_allocations');
        Schema::dropIfExists('batches');
        Schema::dropIfExists('divisions');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('semesters');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('academic_years');
    }
};
