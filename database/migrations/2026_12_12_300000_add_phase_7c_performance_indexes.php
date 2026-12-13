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
        // MySQL may have dropped a foreign key's own index once a composite index
        // led with the same column; put one back so the composite can be dropped.
        $this->keepForeignKeyIndex('marks', 'mark_sheet_id', 'marks_sheet_status_idx');
        $this->keepForeignKeyIndex('student_fees', 'academic_year_id', 'sf_year_status_idx');
        $this->keepForeignKeyIndex('student_enrollments', 'academic_year_id', 'enroll_yr_sem_div_status_idx');
        $this->keepForeignKeyIndex('attendance_sessions', 'division_id', 'att_sess_div_submitted_date_idx');
        $this->keepForeignKeyIndex('fee_installments', 'student_fee_id', 'fi_fee_due_status_idx');
        $this->keepForeignKeyIndex('attendance_records', 'session_id', 'att_rec_session_status_student_idx');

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

    private function keepForeignKeyIndex(string $table, string $column, string $composite): void
    {
        $isForeignKey = collect(Schema::getForeignKeys($table))
            ->contains(fn (array $fk): bool => ($fk['columns'][0] ?? null) === $column);

        $hasOtherIndex = collect(Schema::getIndexes($table))
            ->contains(fn (array $index): bool => $index['name'] !== $composite && ($index['columns'][0] ?? null) === $column);

        if ($isForeignKey && ! $hasOtherIndex) {
            Schema::table($table, fn (Blueprint $t) => $t->index($column));
        }
    }
};
