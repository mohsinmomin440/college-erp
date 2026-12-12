<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\FeeStatus;
use App\Exceptions\Domain\ExamException;
use App\Models\Exam;
use App\Models\FeeInstallment;
use App\Models\HallTicket;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Core\NumberSequenceService;
use App\Services\Core\PdfService;
use App\Services\Core\SettingsService;
use App\Services\Core\UploadService;
use App\Support\VerificationToken;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hall ticket generation (idempotent, sequentially numbered HT/{exam}/0001),
 * defaulter/attendance blocking + Admin override, and PDF rendering with QR.
 */
final class HallTicketService
{
    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly SettingsService $settings,
        private readonly PdfService $pdf,
        private readonly UploadService $uploads,
        private readonly ExamService $exams,
    ) {}

    /**
     * Generate hall tickets for all eligible students of the exam who do not yet
     * have one. Existing tickets and their numbers are never changed.
     *
     * @return array{created: int, blocked: int, skipped: int}
     *
     * @throws ExamException
     */
    public function generate(Exam $exam): array
    {
        return DB::transaction(function () use ($exam): array {
            /** @var Exam $locked */
            $locked = Exam::query()->whereKey($exam->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isAtLeast(ExamStatus::Scheduled)) {
                throw new ExamException('Confirm the exam schedule before generating hall tickets.');
            }

            $scheduledSubjectIds = $locked->schedules()->pluck('subject_id')->map(fn ($id): int => (int) $id)->all();

            if ($scheduledSubjectIds === []) {
                throw new ExamException('Cannot generate hall tickets for an exam without scheduled papers.');
            }

            if ($locked->type === ExamType::Supplementary) {
                // Backlog students are usually promoted already: no current enrollment needed.
                $eligibleIds = $this->exams->studentsWithFailedSubjects($locked->semester_id, $scheduledSubjectIds);
            } else {
                $eligibleIds = StudentEnrollment::query()
                    ->where('academic_year_id', $locked->academic_year_id)
                    ->where('semester_id', $locked->semester_id)
                    ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Detained])
                    ->whereHas('student')
                    ->orderBy('student_id')
                    ->pluck('student_id')
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }

            $existingIds = HallTicket::query()
                ->where('exam_id', $locked->id)
                ->pluck('student_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $missingIds = array_values(array_diff($eligibleIds, $existingIds));
            $skipped = count($eligibleIds) - count($missingIds);

            if ($missingIds === []) {
                return ['created' => 0, 'blocked' => 0, 'skipped' => $skipped];
            }

            $enforceBlocking = $this->settings->bool('exams.block_hall_ticket_if_defaulter', true);
            $minAttendance = (float) $this->settings->get('attendance.min_percent', 75);
            $defaulters = $enforceBlocking ? $this->feeDefaulterIds($missingIds, $locked->academic_year_id) : [];
            $attendanceByStudent = $enforceBlocking ? $this->attendanceByStudent($missingIds, $locked->academic_year_id, $locked->semester_id) : [];
            $calculator = AttendanceCalculator::fromSettings();

            $created = 0;
            $blocked = 0;

            foreach ($missingIds as $studentId) {
                $reasons = [];

                if ($enforceBlocking) {
                    if (in_array($studentId, $defaulters, true)) {
                        $reasons[] = 'Overdue fee installment(s) in this academic year.';
                    }

                    $counts = $attendanceByStudent[$studentId] ?? null;

                    if ($counts !== null) {
                        $percent = $calculator->summarize($counts)['percent'];

                        if ($percent !== null && $percent < $minAttendance) {
                            $reasons[] = sprintf('Semester attendance %.2f%% is below minimum %.2f%%.', $percent, $minAttendance);
                        }
                    }
                }

                $seq = $this->sequences->next('hall_ticket', (string) $locked->id);
                $ticketNo = 'HT/'.$locked->id.'/'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

                HallTicket::query()->create([
                    'student_id' => $studentId,
                    'exam_id' => $locked->id,
                    'ticket_no' => $ticketNo,
                    'blocked_reasons' => $reasons === [] ? null : $reasons,
                    'issued_at' => $reasons === [] ? now() : null,
                    'verification_id' => (string) Str::ulid(),
                ]);

                $created++;

                if ($reasons !== []) {
                    $blocked++;
                }
            }

            return ['created' => $created, 'blocked' => $blocked, 'skipped' => $skipped];
        });
    }

    /**
     * Admin overrides a blocked hall ticket with a mandatory reason.
     *
     * @throws ExamException
     */
    public function override(HallTicket $ticket, string $reason, User $actor): HallTicket
    {
        $trimmed = trim($reason);

        if (mb_strlen($trimmed) < 3) {
            throw new ExamException('Give a reason (at least 3 characters) to override this hall ticket.');
        }

        return DB::transaction(function () use ($ticket, $trimmed, $actor): HallTicket {
            /** @var HallTicket $locked */
            $locked = HallTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($locked->isIssued()) {
                return $locked;
            }

            $locked->forceFill([
                'override_by' => $actor->id,
                'override_reason' => $trimmed,
                'issued_at' => now(),
            ])->save();

            activity('audit')->performedOn($locked)->causedBy($actor)->event('hall_ticket_override')
                ->withProperties(['reason' => $trimmed, 'blocked_reasons' => $locked->blocked_reasons])
                ->log('Hall ticket '.$locked->ticket_no.' override issued');

            return $ticket->refresh();
        });
    }

    public function download(HallTicket $ticket): Response
    {
        return $this->pdf->inline('pdf.hall-ticket', $this->data($ticket), $this->fileName($ticket), 'a4');
    }

    public function content(HallTicket $ticket): string
    {
        return $this->pdf->render('pdf.hall-ticket', $this->data($ticket), 'a4');
    }

    public function fileName(HallTicket $ticket): string
    {
        return str_replace('/', '-', $ticket->ticket_no).'.pdf';
    }

    /** @return array<string, mixed> */
    private function data(HallTicket $ticket): array
    {
        $ticket = HallTicket::query()->with([
            'student.user:id,name',
            'student.course:id,code,name',
            'student.photo',
            'exam.academicYear:id,name',
            'exam.semester.course:id,code,name',
            'exam.schedules' => fn ($q) => $q->with(['subject:id,code,name', 'room:id,name'])->orderBy('date')->orderBy('start_time'),
        ])->findOrFail($ticket->id);

        return [
            'ticket' => $ticket,
            'student' => $ticket->student,
            'exam' => $ticket->exam,
            'schedules' => $ticket->exam->schedules,
            'college' => (string) setting('college.name', config('app.name')),
            'photo' => $ticket->student->photo !== null ? $this->uploads->dataUri($ticket->student->photo) : null,
            'qr' => $this->pdf->qrDataUri(VerificationToken::url(VerificationToken::PURPOSE_HALL_TICKET, $ticket->verification_id), 100),
        ];
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<int>
     */
    private function feeDefaulterIds(array $studentIds, int $academicYearId): array
    {
        return FeeInstallment::query()
            ->join('student_fees', 'student_fees.id', '=', 'fee_installments.student_fee_id')
            ->whereIn('student_fees.student_id', $studentIds)
            ->where('student_fees.academic_year_id', $academicYearId)
            ->where('student_fees.status', '!=', FeeStatus::Cancelled->value)
            ->where('fee_installments.status', FeeStatus::Overdue->value)
            ->distinct()
            ->pluck('student_fees.student_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array{present: int, absent: int, late: int, leave: int}>
     */
    private function attendanceByStudent(array $studentIds, int $academicYearId, int $semesterId): array
    {
        $rows = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
            ->join('subject_allocations as a', 'a.id', '=', 's.subject_allocation_id')
            ->join('divisions as d', 'd.id', '=', 's.division_id')
            ->whereIn('r.student_id', $studentIds)
            ->whereNotNull('s.submitted_at')
            ->where('a.academic_year_id', $academicYearId)
            ->where('d.semester_id', $semesterId)
            ->groupBy('r.student_id')
            ->selectRaw("r.student_id,
                SUM(r.status = 'present') as present, SUM(r.status = 'absent') as absent,
                SUM(r.status = 'late') as late, SUM(r.status = 'leave') as `leave`")
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->student_id] = [
                'present' => (int) $row->present,
                'absent' => (int) $row->absent,
                'late' => (int) $row->late,
                'leave' => (int) $row->leave,
            ];
        }

        return $result;
    }
}
