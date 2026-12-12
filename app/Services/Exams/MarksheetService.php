<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\ResultStatus;
use App\Exceptions\Domain\ExamException;
use App\Models\CgpaSnapshot;
use App\Models\Result;
use App\Services\Core\PdfService;
use App\Support\VerificationToken;
use Illuminate\Http\Response;

/**
 * On-demand marksheet PDF renderer (Module 11, §4.7).
 * Rendered from the published result rows (like fee receipts) and carries
 * a QR code pointing to the public HMAC-signed result verification endpoint.
 */
final class MarksheetService
{
    public function __construct(private readonly PdfService $pdf) {}

    public function download(Result $result): Response
    {
        $this->assertDownloadable($result);

        return $this->pdf->inline('pdf.marksheet', $this->data($result), $this->fileName($result), 'a4');
    }

    public function content(Result $result): string
    {
        $this->assertDownloadable($result);

        return $this->pdf->render('pdf.marksheet', $this->data($result), 'a4');
    }

    public function fileName(Result $result): string
    {
        $result->loadMissing(['student:id,enrollment_no', 'semester:id,number']);

        return 'marksheet-'.$result->student->enrollment_no.'-sem'.$result->semester->number.'.pdf';
    }

    private function assertDownloadable(Result $result): void
    {
        if ($result->published_at === null || $result->result_status === ResultStatus::Withheld) {
            throw new ExamException('Marksheet is only available for published, non-withheld results.');
        }
    }

    /** @return array<string, mixed> */
    private function data(Result $result): array
    {
        $result = Result::query()->with([
            'student.user:id,name',
            'student.course:id,code,name',
            'exam.academicYear:id,name',
            'semester:id,number,name',
            'subjects.subject:id,code,name',
        ])->findOrFail($result->id);

        $snapshot = CgpaSnapshot::query()
            ->where('student_id', $result->student_id)
            ->where('semester_id', $result->semester_id)
            ->first();

        return [
            'result' => $result,
            'student' => $result->student,
            'exam' => $result->exam,
            'semester' => $result->semester,
            'snapshot' => $snapshot,
            'college' => (string) setting('college.name', config('app.name')),
            'address' => (string) setting('college.address', ''),
            'qr' => $this->pdf->qrDataUri(VerificationToken::url(VerificationToken::PURPOSE_RESULT, $result->verification_id), 100),
        ];
    }
}
