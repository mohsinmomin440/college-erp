<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->index(['session_id', 'status', 'student_id'], 'att_rec_session_status_student_idx');
        });

        Schema::table('attendance_sessions', function (Blueprint $table): void {
            $table->index(['submitted_at', 'date', 'division_id'], 'att_sess_submitted_date_div_idx');
            $table->index(['division_id', 'submitted_at', 'date'], 'att_sess_div_submitted_date_idx');
        });

        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->index(['academic_year_id', 'semester_id', 'division_id', 'status'], 'enroll_yr_sem_div_status_idx');
        });

        Schema::table('student_fees', function (Blueprint $table): void {
            $table->index(['academic_year_id', 'status'], 'sf_year_status_idx');
        });

        Schema::table('fee_installments', function (Blueprint $table): void {
            $table->index(['student_fee_id', 'due_date', 'status'], 'fi_fee_due_status_idx');
            $table->index(['status', 'due_date'], 'fi_status_due_idx');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['paid_at', 'status', 'amount_paise', 'refunded_paise'], 'pay_paid_status_amt_ref_idx');
        });

        Schema::table('marks', function (Blueprint $table): void {
            $table->index(['mark_sheet_id', 'status'], 'marks_sheet_status_idx');
        });

        Schema::table('notices', function (Blueprint $table): void {
            $table->index(['publish_at', 'expires_at', 'is_pinned'], 'notices_pub_exp_pinned_idx');
        });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->index(['log_name', 'created_at'], 'act_log_name_created_idx');
            $table->index(['event', 'created_at'], 'act_log_event_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex('act_log_event_created_idx');
            $table->dropIndex('act_log_name_created_idx');
        });

        Schema::table('notices', function (Blueprint $table): void {
            $table->dropIndex('notices_pub_exp_pinned_idx');
        });

        Schema::table('marks', function (Blueprint $table): void {
            $table->dropIndex('marks_sheet_status_idx');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('pay_paid_status_amt_ref_idx');
        });

        Schema::table('fee_installments', function (Blueprint $table): void {
            $table->dropIndex('fi_status_due_idx');
            $table->dropIndex('fi_fee_due_status_idx');
        });

        Schema::table('student_fees', function (Blueprint $table): void {
            $table->dropIndex('sf_year_status_idx');
        });

        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->dropIndex('enroll_yr_sem_div_status_idx');
        });

        Schema::table('attendance_sessions', function (Blueprint $table): void {
            $table->dropIndex('att_sess_div_submitted_date_idx');
            $table->dropIndex('att_sess_submitted_date_div_idx');
        });

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->dropIndex('att_rec_session_status_student_idx');
        });
    }
};
