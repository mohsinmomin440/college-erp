<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5C — revaluation requests and certificate requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revaluation_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('result_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('reason', 500);
            $table->string('status', 20)->default('requested');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->decimal('old_external', 5, 2)->nullable();
            $table->decimal('new_external', 5, 2)->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'exam_id', 'subject_id']);
            $table->index('status');
        });

        Schema::create('certificate_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('purpose', 500);
            $table->string('status', 20)->default('requested');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->string('certificate_no', 40)->nullable()->unique();
            $table->unsignedSmallInteger('copy_no')->default(1);
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('pdf_upload_id')->nullable()->constrained('uploads')->nullOnDelete();
            $table->foreignId('result_id')->nullable()->constrained('results')->restrictOnDelete();
            $table->date('leaving_date')->nullable();
            $table->string('verification_id', 26)->unique();
            $table->timestamps();
            $table->index(['student_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_requests');
        Schema::dropIfExists('revaluation_requests');
    }
};
