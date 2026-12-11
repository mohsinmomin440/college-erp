<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Roadmap 6.3 People: faculties, staff_profiles. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('employee_code', 30)->unique();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('designation', 100);
            $table->string('qualification', 150)->nullable();
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->date('joining_date')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->foreign('hod_faculty_id')->references('id')->on('faculties')->nullOnDelete();
        });

        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('employee_code', 30)->unique();
            $table->string('designation', 100);
            $table->date('joining_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_profiles');
        Schema::table('departments', function (Blueprint $table) {
            $table->dropForeign(['hod_faculty_id']);
        });
        Schema::dropIfExists('faculties');
    }
};
