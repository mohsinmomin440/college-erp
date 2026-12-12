<?php

declare(strict_types=1);

namespace App\Services\Certificates;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\EnrollmentStatus;
use App\Enums\FeeStatus;
use App\Enums\StudentStatus;
use App\Events\CertificateIssued;
use App\Exceptions\Domain\CertificateException;
use App\Models\AcademicYear;
use App\Models\CertificateRequest;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFee;
use App\Models\Upload;
use App\Models\User;
use App\Services\Core\NumberSequenceService;
use App\Services\Core\PdfService;
use App\Services\Core\UploadService;
use App\Services\Fees\FeeLedgerService;
use App\Support\Money;
use App\Support\VerificationToken;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Student certificates workflow (Module 14, §5.2):
 * Request → Approve (with TC fee no-dues check + leaving date) → Issue
 * (sequential number per type/year + frozen PDF stored privately via UploadService)
 * → Reissue (DUPLICATE copy).
 */
final class CertificateService
{
    public function __construct(
        private readonly FeeLedgerService $ledger,
        private readonly NumberSequenceService $sequences,
        private readonly PdfService $pdf,
        private readonly UploadService $uploads,
    ) {}

    /** @var list<Upload> PDFs written during the running transaction */
    private array $storedInTransaction = [];

    /**
     * @throws CertificateException
     */
    public function request(
        Student $student,
        CertificateType $type,
        string $purpose,
        User $actor,
        ?int $resultId = null,
    ): CertificateRequest {
        $trimmedPurpose = trim($purpose);

        if (mb_strlen($trimmedPurpose) < 3) {
            throw new CertificateException('Provide a purpose (at least 3 characters) for the certificate.');
        }

        if ($type === CertificateType::MarksheetCopy) {
            if ($resultId === null) {
                throw new CertificateException('Select a published result for a marksheet copy.');
            }

            $result = Result::query()->where('student_id', $student->id)->find($resultId);

            if ($result === null || ! $result->isPublishedAndVisible()) {
                throw new CertificateException('Marksheet copy can only be requested for your published, non-withheld results.');
            }
        } else {
            $resultId = null;
        }

        $openExists = CertificateRequest::query()
            ->where('student_id', $student->id)
            ->where('type', $type)
            ->whereIn('status', [CertificateStatus::Requested, CertificateStatus::Approved])
            ->exists();

        if ($openExists) {
            throw new CertificateException('An open '.$type->label().' request already exists for this student.');
        }

        $request = DB::transaction(fn (): CertificateRequest => CertificateRequest::query()->create([
            'student_id' => $student->id,
            'type' => $type,
            'purpose' => $trimmedPurpose,
            'status' => CertificateStatus::Requested,
            'requested_by' => $actor->id,
            'result_id' => $resultId,
            'copy_no' => 1,
            'verification_id' => (string) Str::ulid(),
        ]));

        activity('audit')->performedOn($request)->causedBy($actor)->event('requested')
            ->withProperties(['type' => $type->value, 'purpose' => $trimmedPurpose])
            ->log('Certificate requested: '.$type->label());

        return $request;
    }

    /**
     * @throws CertificateException
     */
    public function reject(CertificateRequest $request, string $remarks, User $actor): CertificateRequest
    {
        $trimmed = trim($remarks);

        if (mb_strlen($trimmed) < 3) {
            throw new CertificateException('Provide remarks (at least 3 characters) when rejecting a certificate request.');
        }

        DB::transaction(function () use ($request, $trimmed, $actor): void {
            /** @var CertificateRequest $locked */
            $locked = CertificateRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isOpen()) {
                throw new CertificateException('Only open certificate requests can be rejected.');
            }

            $locked->forceFill([
                'status' => CertificateStatus::Rejected,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'remarks' => $trimmed,
            ])->save();

            activity('audit')->performedOn($locked)->causedBy($actor)->event('rejected')
                ->withProperties(['remarks' => $trimmed])
                ->log('Certificate request rejected');
        });

        return $request->refresh();
    }

    /**
     * @throws CertificateException
     */
    public function approve(
        CertificateRequest $request,
        User $actor,
        ?Carbon $leavingDate = null,
        ?string $remarks = null,
    ): CertificateRequest {
        DB::transaction(function () use ($request, $actor, $leavingDate, $remarks): void {
            /** @var CertificateRequest $locked */
            $locked = CertificateRequest::query()->with('student')->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CertificateStatus::Requested) {
                throw new CertificateException('Only Requested certificates can be approved.');
            }

            $leavingDateString = null;

            if ($locked->type === CertificateType::Tc) {
                if ($leavingDate === null) {
                    throw new CertificateException('A leaving date is required to approve a Transfer Certificate.');
                }

                if ($leavingDate->copy()->startOfDay()->lt(today())) {
                    throw new CertificateException('Leaving date must be today or in the future.');
                }

                $this->assertNoFeeDues($locked->student);
                $leavingDateString = $leavingDate->toDateString();
            }

            $locked->forceFill([
                'status' => CertificateStatus::Approved,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'leaving_date' => $leavingDateString,
                'remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            ])->save();

            activity('audit')->performedOn($locked)->causedBy($actor)->event('approved')
                ->withProperties(['leaving_date' => $locked->leaving_date?->toDateString()])
                ->log('Certificate request approved');
        });

        return $request->refresh();
    }

    /**
     * Issue certificate: sequential number {prefix}/{year}/0001, render and store
     * frozen PDF privately, mark TC student/enrollment, and dispatch CertificateIssued.
     *
     * @throws CertificateException
     */
    public function issue(CertificateRequest $request, User $actor): CertificateRequest
    {
        $issued = $this->transactionWithFileCleanup(function () use ($request, $actor): CertificateRequest {
            /** @var CertificateRequest $locked */
            $locked = CertificateRequest::query()
                ->with(['student.user', 'student.course.department', 'student.currentSemester', 'student.academicYear', 'result.exam', 'result.semester', 'result.subjects.subject'])
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== CertificateStatus::Approved) {
                throw new CertificateException('Approve the certificate request before issuing it.');
            }

            if ($locked->type === CertificateType::Tc) {
                $this->assertNoFeeDues($locked->student);
            }

            $yearName = (AcademicYear::current() ?? $locked->student->academicYear)->name;
            $scope = $locked->type->prefix().'/'.$yearName;
            $seq = $this->sequences->next('certificate', $scope);
            $certificateNo = $scope.'/'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $issuedAt = now();

            $locked->forceFill([
                'status' => CertificateStatus::Issued,
                'certificate_no' => $certificateNo,
                'copy_no' => 1,
                'issued_at' => $issuedAt,
                'decided_by' => $locked->decided_by ?? $actor->id,
                'decided_at' => $locked->decided_at ?? $issuedAt,
            ])->save();

            $upload = $this->renderAndStorePdf($locked, $actor);
            $locked->forceFill(['pdf_upload_id' => $upload->id])->save();

            if ($locked->type === CertificateType::Tc) {
                $locked->student->forceFill(['status' => StudentStatus::TcIssued])->save();
                StudentEnrollment::query()
                    ->where('student_id', $locked->student_id)
                    ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Detained])
                    ->update(['status' => EnrollmentStatus::Left->value]);
            }

            activity('audit')->performedOn($locked)->causedBy($actor)->event('issued')
                ->withProperties(['certificate_no' => $certificateNo, 'copy_no' => 1])
                ->log('Certificate issued: '.$certificateNo);

            return $locked;
        });

        CertificateIssued::dispatch($issued);

        return $request->refresh();
    }

    /**
     * Reissue an existing certificate as DUPLICATE copy (copy_no + 1), freezing
     * a new PDF stamped DUPLICATE with the same certificate_no.
     *
     * @throws CertificateException
     */
    public function reissue(CertificateRequest $request, User $actor): CertificateRequest
    {
        $this->transactionWithFileCleanup(function () use ($request, $actor): void {
            /** @var CertificateRequest $locked */
            $locked = CertificateRequest::query()
                ->with(['student.user', 'student.course.department', 'student.currentSemester', 'student.academicYear', 'result.exam', 'result.semester', 'result.subjects.subject'])
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== CertificateStatus::Issued || $locked->certificate_no === null) {
                throw new CertificateException('Only issued certificates can be reissued as duplicates.');
            }

            $locked->forceFill(['copy_no' => $locked->copy_no + 1])->save();
            $upload = $this->renderAndStorePdf($locked, $actor);
            $locked->forceFill(['pdf_upload_id' => $upload->id])->save();

            activity('audit')->performedOn($locked)->causedBy($actor)->event('reissued')
                ->withProperties(['certificate_no' => $locked->certificate_no, 'copy_no' => $locked->copy_no])
                ->log('Duplicate certificate issued: '.$locked->certificate_no.' (Copy #'.$locked->copy_no.')');
        });

        return $request->refresh();
    }

    public function download(CertificateRequest $request): StreamedResponse
    {
        $upload = $request->pdfUpload;

        if ($request->status !== CertificateStatus::Issued || $upload === null) {
            throw new CertificateException('This certificate PDF is not available.');
        }

        return $this->uploads->response($upload);
    }

    /**
     * Reuse Fees module models/services to ensure zero outstanding dues.
     * Library is treated as clear (no library module in Phase 5; recorded in DECISIONS).
     *
     * @throws CertificateException
     */
    private function assertNoFeeDues(Student $student): void
    {
        $invoiceIds = StudentFee::query()
            ->where('student_id', $student->id)
            ->where('status', '!=', FeeStatus::Cancelled->value)
            ->pluck('id');

        $duePaise = 0;

        foreach ($invoiceIds as $invoiceId) {
            $lockedFee = $this->ledger->lock((int) $invoiceId);
            $this->ledger->recalculateFines($lockedFee);
            $this->ledger->refresh($lockedFee);
            $duePaise += $lockedFee->outstanding()->paise;
        }

        if ($duePaise > 0) {
            throw new CertificateException(
                'Cannot issue TC: student has outstanding fee dues of '.Money::ofPaise($duePaise)->format().'.',
            );
        }
    }

    /**
     * Run $work in a transaction. A PDF stored inside it is a file on disk that
     * a rollback cannot undo, so delete it when the transaction fails.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function transactionWithFileCleanup(Closure $work): mixed
    {
        $this->storedInTransaction = [];

        try {
            return DB::transaction($work);
        } catch (Throwable $e) {
            $this->uploads->deleteFiles(...$this->storedInTransaction);

            throw $e;
        } finally {
            $this->storedInTransaction = [];
        }
    }

    private function renderAndStorePdf(CertificateRequest $cert, User $actor): Upload
    {
        $bytes = $this->pdf->render('pdf.certificate', [
            'certificate' => $cert,
            'student' => $cert->student,
            'college' => (string) setting('college.name', config('app.name')),
            'address' => (string) setting('college.address', ''),
            'qr' => $this->pdf->qrDataUri(VerificationToken::url(VerificationToken::PURPOSE_CERTIFICATE, $cert->verification_id), 100),
            'isDuplicate' => $cert->copy_no > 1,
        ], 'a4');

        $fileName = str_replace('/', '-', (string) $cert->certificate_no).'-copy'.$cert->copy_no.'.pdf';

        $upload = $this->uploads->storeContents(
            $bytes,
            $fileName,
            'application/pdf',
            'certificates/'.$cert->student_id,
            $cert,
            $actor->id,
        );
        $this->storedInTransaction[] = $upload;

        return $upload;
    }
}
