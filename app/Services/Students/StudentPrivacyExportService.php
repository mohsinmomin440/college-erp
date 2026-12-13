<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\Jobs\ExportStudentDataJob;
use App\Models\AdmissionDocument;
use App\Models\AttendanceRecord;
use App\Models\FeeInstallment;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Result;
use App\Models\ResultSubject;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFee;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\ReportReadyNotification;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Core\UploadService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Generates a portable JSON + uploaded-documents ZIP archive of one student's
 * personal data for privacy / data-portability requests (Phase 7B).
 */
final class StudentPrivacyExportService
{
    public const QUEUE_RECORD_THRESHOLD = 500;

    public function __construct(
        private readonly AttendanceReportService $attendanceReports,
        private readonly UploadService $uploads,
    ) {}

    public function shouldQueue(Student $student): bool
    {
        $total = $student->enrollments()->count()
            + $student->invoices()->count()
            + $student->results()->count()
            + AttendanceRecord::query()->where('student_id', $student->id)->count();

        return $total > self::QUEUE_RECORD_THRESHOLD;
    }

    public function queueExport(Student $student, User $actor): void
    {
        ExportStudentDataJob::dispatch($student->id, $actor->getKey());
    }

    public function generateQueuedExport(Student $student, User $actor): Upload
    {
        $archive = $this->buildZipArchive($student, $actor);

        $upload = $this->uploads->storeContents(
            $archive['bytes'],
            $archive['filename'],
            'application/zip',
            'exports/'.$actor->getKey(),
            $actor,
            $actor->getKey(),
        );

        $actor->notify(new ReportReadyNotification('Student Data Export — '.$student->enrollment_no, 'zip', $upload->id));

        return $upload;
    }

    /**
     * @return array{bytes: string, filename: string}
     */
    public function exportSync(Student $student, User $actor): array
    {
        return $this->buildZipArchive($student, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(Student $student): array
    {
        $student->load([
            'user:id,name,email,phone,login_id,status,locale,last_login_at,created_at',
            'course:id,code,name,department_id',
            'course.department:id,code,name',
            'currentSemester:id,number,name',
            'division:id,name',
            'academicYear:id,name',
            'batches:id,name',
            'photo:id,disk,path,original_name,mime,size',
            'admission:id,application_no,status',
            'admission.documents.upload:id,disk,path,original_name,mime,size',
            'guardians:id,user_id,name,relation,phone,email,occupation',
            'guardians.user:id,email,status',
            'enrollments.academicYear:id,name',
            'enrollments.semester:id,number,name',
            'enrollments.division:id,name',
            'invoices.academicYear:id,name',
            'invoices.structure:id,name',
            'invoices.installments',
            'invoices.payments.receipt',
            'results.exam:id,name,type',
            'results.semester:id,number,name',
            'results.subjects.subject:id,code,name',
        ]);

        $attendance = $this->attendanceReports->forStudent($student);
        $documents = $this->documentEntries($student);

        return [
            'exported_at' => now()->toIso8601String(),
            'student_id' => $student->id,
            'profile' => [
                'enrollment_no' => $student->enrollment_no,
                'name' => $student->user->name,
                'email' => $student->user->email,
                'phone' => $student->phone,
                'login_id' => $student->user->login_id,
                'account_status' => $student->user->status->value,
                'locale' => $student->user->locale,
                'dob' => $student->dob->toDateString(),
                'gender' => $student->gender->value,
                'category' => $student->category->value,
                'blood_group' => $student->blood_group,
                'address' => [
                    'line' => $student->address_line,
                    'city' => $student->city,
                    'state' => $student->state,
                    'pincode' => $student->pincode,
                ],
                'status' => $student->status->value,
                'department' => $student->course->department ? [
                    'code' => $student->course->department->code,
                    'name' => $student->course->department->name,
                ] : null,
                'course' => [
                    'code' => $student->course->code,
                    'name' => $student->course->name,
                ],
                'current_semester' => [
                    'number' => $student->currentSemester->number,
                    'name' => $student->currentSemester->name,
                ],
                'division' => $student->division?->name,
                'academic_year' => $student->academicYear->name,
                'batches' => $student->batches->pluck('name')->values()->all(),
                'admission_application_no' => $student->admission?->application_no,
            ],
            'guardians' => $student->guardians->map(fn (Guardian $guardian): array => [
                'name' => $guardian->name,
                'relation' => $guardian->relation->value,
                'phone' => $guardian->phone,
                'email' => $guardian->email,
                'occupation' => $guardian->occupation,
                'portal_email' => $guardian->user?->email,
            ])->values()->all(),
            'enrollments' => $student->enrollments->map(fn (StudentEnrollment $enrollment): array => [
                'academic_year' => $enrollment->academicYear->name,
                'semester_number' => $enrollment->semester->number,
                'semester_name' => $enrollment->semester->name,
                'division' => $enrollment->division->name,
                'status' => $enrollment->status->value,
            ])->values()->all(),
            'attendance_summary' => $attendance,
            'fees' => $student->invoices->map(fn (StudentFee $invoice): array => [
                'invoice_no' => $invoice->invoice_no,
                'academic_year' => $invoice->academicYear->name,
                'structure' => $invoice->structure->name,
                'gross_paise' => $invoice->gross_paise->paise,
                'concession_paise' => $invoice->concession_paise->paise,
                'net_paise' => $invoice->net_paise->paise,
                'paid_paise' => $invoice->paid_paise->paise,
                'status' => $invoice->status->value,
                'installments' => $invoice->installments->map(fn (FeeInstallment $inst): array => [
                    'sequence' => $inst->sequence,
                    'due_date' => $inst->due_date->toDateString(),
                    'amount_paise' => $inst->amount_paise->paise,
                    'paid_paise' => $inst->paid_paise->paise,
                    'fine_paise' => $inst->fine_paise->paise,
                    'fine_paid_paise' => $inst->fine_paid_paise->paise,
                    'status' => $inst->status->value,
                ])->values()->all(),
                'payments' => $invoice->payments->map(fn (Payment $payment): array => [
                    'reference_no' => $payment->reference_no,
                    'mode' => $payment->mode->value,
                    'status' => $payment->status->value,
                    'amount_paise' => $payment->amount_paise->paise,
                    'refunded_paise' => $payment->refunded_paise->paise,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                    'receipt_no' => $payment->receipt?->receipt_no,
                ])->values()->all(),
            ])->values()->all(),
            'results' => $student->results->map(fn (Result $result): array => [
                'exam' => $result->exam->name,
                'exam_type' => $result->exam->type->value,
                'semester' => $result->semester->name,
                'total_marks' => $result->total_marks,
                'max_marks' => $result->max_marks,
                'percentage' => $result->percentage,
                'sgpa' => $result->sgpa,
                'status' => $result->result_status->value,
                'backlog_count' => $result->backlog_count,
                'published_at' => $result->published_at?->toIso8601String(),
                'withheld_reason' => $result->withheld_reason,
                'verification_id' => $result->verification_id,
                'subjects' => $result->subjects->map(fn (ResultSubject $item): array => [
                    'code' => $item->subject->code,
                    'name' => $item->subject->name,
                    'internal' => $item->internal,
                    'external' => $item->external,
                    'total' => $item->total,
                    'max_total' => $item->max_total,
                    'grade' => $item->grade,
                    'grade_point' => $item->grade_point,
                    'credits' => $item->credits,
                    'credits_earned' => $item->credits_earned,
                    'is_pass' => $item->is_pass,
                    'is_absent' => $item->is_absent,
                ])->values()->all(),
            ])->values()->all(),
            'uploaded_documents' => array_map(fn (array $entry): array => [
                'kind' => $entry['kind'],
                'upload_id' => $entry['upload']->id,
                'original_name' => $entry['upload']->original_name,
                'mime' => $entry['upload']->mime,
                'size' => $entry['upload']->size,
                'zip_entry' => $entry['zip_entry'],
            ], $documents),
        ];
    }

    /**
     * @return array{bytes: string, filename: string}
     */
    private function buildZipArchive(Student $student, User $actor): array
    {
        $payload = $this->buildPayload($student);
        $documents = $this->documentEntries($student);
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $tmpPath = tempnam(sys_get_temp_dir(), 'erp_privacy_');

        if ($tmpPath === false) {
            throw new RuntimeException('Unable to allocate temporary file for student data archive.');
        }

        $zip = new ZipArchive;
        $includedFiles = 0;

        try {
            if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create ZIP archive.');
            }

            $zip->addFromString('student-data.json', $json);

            foreach ($documents as $entry) {
                /** @var Upload $upload */
                $upload = $entry['upload'];
                $disk = Storage::disk($upload->disk);

                if ($disk->exists($upload->path)) {
                    $contents = $disk->get($upload->path);

                    if ($contents !== null) {
                        $zip->addFromString($entry['zip_entry'], $contents);
                        $includedFiles++;
                    }
                }
            }

            $zip->close();
            $bytes = file_get_contents($tmpPath);

            if ($bytes === false) {
                throw new RuntimeException('Unable to read generated ZIP archive.');
            }
        } finally {
            @unlink($tmpPath);
        }

        activity('audit')
            ->performedOn($student)
            ->causedBy($actor)
            ->event('privacy_export')
            ->withProperties([
                'enrollment_no' => $student->enrollment_no,
                'included_files' => $includedFiles,
            ])
            ->log('Exported student personal data archive');

        $slug = Str::slug($student->enrollment_no ?: 'student-'.$student->id);

        return [
            'bytes' => $bytes,
            'filename' => "student-data-{$slug}-".now()->format('Ymd-His').'.zip',
        ];
    }

    /**
     * @return list<array{kind: string, upload: Upload, zip_entry: string}>
     */
    private function documentEntries(Student $student): array
    {
        $entries = [];

        if ($student->photo instanceof Upload) {
            $entries[] = [
                'kind' => 'photo',
                'upload' => $student->photo,
                'zip_entry' => $this->zipEntryPath('photo', $student->photo),
            ];
        }

        if ($student->admission !== null) {
            foreach ($student->admission->documents as $document) {
                /** @var AdmissionDocument $document */
                if ($document->relationLoaded('upload')) {
                    $entries[] = [
                        'kind' => $document->type->value,
                        'upload' => $document->upload,
                        'zip_entry' => $this->zipEntryPath($document->type->value, $document->upload),
                    ];
                }
            }
        }

        return $entries;
    }

    private function zipEntryPath(string $kind, Upload $upload): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($upload->original_name)) ?: 'file';

        return 'documents/'.$upload->id.'-'.Str::slug($kind).'-'.$base;
    }
}
