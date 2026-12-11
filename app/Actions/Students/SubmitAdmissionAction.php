<?php

declare(strict_types=1);

namespace App\Actions\Students;

use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Exceptions\Domain\AdmissionException;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\Course;
use App\Models\Upload;
use App\Services\Core\NumberSequenceService;
use App\Services\Core\UploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Public admission form → `admissions` row (status submitted) + documents, for
 * the current academic year. Application number APP-{year}-{0001}.
 * One open or approved application per email / phone per course and year.
 */
final class SubmitAdmissionAction
{
    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly UploadService $uploads,
    ) {}

    /**
     * @param  array<string, UploadedFile>  $documents  DocumentType value => file
     *
     * @throws AdmissionException
     */
    public function execute(Course $course, StudentData $student, GuardianData $guardian, ?string $previousSchool, string $previousMarks, array $documents, ?string $ip = null): Admission
    {
        $year = AcademicYear::current();

        if ($year === null || ! $year->is_active) {
            throw new AdmissionException('Admissions are closed: no academic year is open.');
        }

        if (! $course->is_active) {
            throw new AdmissionException('This course is not accepting applications.');
        }

        foreach (DocumentType::cases() as $type) {
            if ($type->isRequired() && ! isset($documents[$type->value])) {
                throw new AdmissionException($type->label().' is required.');
            }
        }

        $stored = [];

        try {
            return DB::transaction(function () use ($year, $course, $student, $guardian, $previousSchool, $previousMarks, $documents, $ip, &$stored): Admission {
                $duplicate = Admission::query()
                    ->where('academic_year_id', $year->id)->where('course_id', $course->id)
                    ->whereNotIn('status', [AdmissionStatus::Rejected])
                    ->where(fn ($q) => $q->where('email', $student->email)->orWhere('phone', $student->phone))
                    ->lockForUpdate()->exists();

                if ($duplicate) {
                    throw new AdmissionException('An application with this email or phone number is already being processed for this course.');
                }

                $admission = Admission::query()->create([
                    'application_no' => $this->sequences->nextFormatted('admission', 'APP-'.$year->start_date->format('Y')),
                    'academic_year_id' => $year->id,
                    'course_id' => $course->id,
                    'name' => $student->name,
                    'email' => $student->email,
                    'phone' => $student->phone,
                    ...array_diff_key($student->studentAttributes(), ['phone' => true]),
                    'previous_school' => $previousSchool,
                    'previous_marks' => $previousMarks,
                    'guardian_name' => $guardian->name,
                    'guardian_relation' => $guardian->relation,
                    'guardian_phone' => $guardian->phone,
                    'guardian_email' => $guardian->email,
                    'guardian_occupation' => $guardian->occupation,
                    'status' => AdmissionStatus::Submitted,
                    'submitted_ip' => $ip,
                ]);

                foreach ($documents as $type => $file) {
                    $upload = $this->uploads->store($file, 'admissions/'.$admission->id, $admission);
                    $stored[] = $upload;
                    AdmissionDocument::query()->create([
                        'admission_id' => $admission->id,
                        'type' => DocumentType::from($type),
                        'upload_id' => $upload->id,
                        'status' => DocumentStatus::Pending,
                    ]);
                }

                return $admission;
            });
        } catch (Throwable $e) {
            /** @var list<Upload> $stored */
            $this->uploads->deleteFiles(...$stored); // the rows rolled back; remove the files too

            throw $e;
        }
    }
}
