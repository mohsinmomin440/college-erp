<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 — fees and payments (roadmap 6.6). All money columns are integer
 * paise (bigint unsigned); never floats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_refundable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('category', 10)->nullable(); // null = every category
            $table->string('name');
            $table->unsignedBigInteger('fine_per_day_paise')->default(0);
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->unsignedBigInteger('max_fine_paise')->default(0);
            $table->boolean('is_active')->default(true);
            // MySQL treats NULLs as distinct in unique indexes: compare stored keys instead.
            $table->unsignedBigInteger('semester_key')->storedAs('IFNULL(semester_id, 0)');
            $table->string('category_key', 10)->storedAs("IFNULL(category, '')");
            $table->timestamps();
            $table->unique(['academic_year_id', 'course_id', 'semester_key', 'category_key'], 'fee_structures_scope_unique');
        });

        Schema::create('fee_structure_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->timestamps();
            $table->unique(['fee_structure_id', 'fee_head_id']);
        });

        Schema::create('fee_installment_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_structure_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->unsignedSmallInteger('percent_bp'); // basis points: 5000 = 50%
            $table->date('due_date');
            $table->timestamps();
            $table->unique(['fee_structure_id', 'sequence'], 'fee_templates_sequence_unique');
        });

        Schema::create('student_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_structure_id')->constrained()->restrictOnDelete();
            $table->string('invoice_no', 30)->unique();
            $table->unsignedBigInteger('gross_paise');
            $table->unsignedBigInteger('concession_paise')->default(0);
            $table->unsignedBigInteger('net_paise');
            $table->unsignedBigInteger('paid_paise')->default(0); // principal only; fines are on installments
            $table->string('status', 15)->default('pending');
            $table->timestamps();
            $table->unique(['student_id', 'academic_year_id', 'fee_structure_id'], 'student_fees_invoice_unique');
            $table->index('status');
        });

        Schema::create('student_fee_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_fee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->timestamps();
        });

        Schema::create('fee_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_fee_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->date('due_date');
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('paid_paise')->default(0);
            $table->unsignedBigInteger('fine_paise')->default(0);      // fine charged (recomputed, never incremented)
            $table->unsignedBigInteger('fine_paid_paise')->default(0);
            $table->timestamp('fine_waived_at')->nullable();
            $table->foreignId('fine_waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('fine_waive_reason', 500)->nullable();
            $table->string('status', 15)->default('pending');
            $table->timestamps();
            $table->unique(['student_fee_id', 'sequence']);
            $table->index(['due_date', 'status']);
        });

        Schema::create('concessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_fee_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 15);
            $table->unsignedBigInteger('amount_paise')->nullable();
            $table->unsignedSmallInteger('percent_bp')->nullable();
            $table->unsignedBigInteger('applied_paise')->default(0);
            $table->string('reason', 500);
            $table->string('status', 15)->default('requested');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_remarks', 500)->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_fee_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('mode', 10);
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('refunded_paise')->default(0);
            $table->string('status', 15);
            $table->string('reference_no', 64)->unique(); // idempotency key of the attempt
            $table->string('instrument_no', 64)->nullable(); // cheque / DD / UPI reference
            $table->string('razorpay_order_id', 64)->nullable()->unique();
            $table->string('razorpay_payment_id', 64)->nullable()->unique();
            $table->string('razorpay_signature', 128)->nullable();
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
            $table->index(['student_fee_id', 'status']);
            $table->index(['status', 'paid_at']);
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_installment_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_paise');   // principal; negative rows reverse a refund
            $table->bigInteger('fine_paise');
            $table->foreignId('refund_id')->nullable(); // set on reversal rows
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->string('reason', 500);
            $table->string('status', 15)->default('requested');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_remarks', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->foreign('refund_id')->references('id')->on('refunds')->nullOnDelete();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no', 30)->unique();
            $table->string('type', 15); // payment | credit_note
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->timestamp('issued_at');
            // One payment receipt per payment; credit notes are keyed by refund.
            $table->unsignedBigInteger('payment_receipt_key')->nullable()->storedAs("IF(type = 'payment', payment_id, NULL)");
            $table->timestamps();
            $table->unique('payment_receipt_key');
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_id', 100);
            $table->string('event', 60);
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::table('payment_allocations', fn (Blueprint $t) => $t->dropForeign(['refund_id']));
        foreach (['webhook_events', 'receipts', 'refunds', 'payment_allocations', 'payments', 'concessions', 'fee_installments',
            'student_fee_items', 'student_fees', 'fee_installment_templates', 'fee_structure_items', 'fee_structures', 'fee_heads'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
