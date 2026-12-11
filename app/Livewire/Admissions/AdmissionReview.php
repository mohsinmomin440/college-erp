<?php

declare(strict_types=1);

namespace App\Livewire\Admissions;

use App\Actions\Students\ApproveAdmissionAction;
use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\Division;
use App\Models\User;
use App\Services\Students\AdmissionReviewService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Review one application: documents, status, approval into a division. */
final class AdmissionReview extends Component
{
    #[Locked]
    public int $admissionId;

    public string $division_id = '';

    public string $remarks = '';

    /** @var array<int, string> document id => rejection reason */
    public array $documentRemarks = [];

    public function mount(Admission $admission): void
    {
        $this->authorize('view', $admission);
        $this->admissionId = $admission->id;
        $this->remarks = (string) $admission->remarks;
    }

    public function verifyDocument(int $documentId): void
    {
        $this->documentAction($documentId, DocumentStatus::Verified, 'Document verified.');
    }

    public function rejectDocument(int $documentId): void
    {
        $this->documentAction($documentId, DocumentStatus::Rejected, 'Document rejected.');
    }

    public function moveTo(string $status): void
    {
        $admission = $this->admission();
        $this->authorize('review', $admission);
        $target = AdmissionStatus::tryFrom($status);
        abort_if($target === null, 404);

        $this->validate(['remarks' => ['nullable', 'string', 'max:1000']]);

        try {
            app(AdmissionReviewService::class)->moveTo($admission, $target, $this->actor(), $this->remarks !== '' ? $this->remarks : null);
            Toast::success('Application marked '.strtolower($target->label()).'.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function approve(ApproveAdmissionAction $approve): void
    {
        $admission = $this->admission();
        $this->authorize('approve', $admission);

        $this->validate(['division_id' => ['required', 'integer', Rule::exists('divisions', 'id')
            ->where('course_id', $admission->course_id)->where('academic_year_id', $admission->academic_year_id)]],
            ['division_id.exists' => 'Pick a division of the applied course in the admission year.']);

        try {
            $student = $approve->execute($admission, Division::query()->findOrFail((int) $this->division_id), $this->actor());
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        Toast::success('Admission approved. Enrollment number '.$student->enrollment_no.'.');
        $this->redirectRoute('students.show', ['student' => $student->id], navigate: true);
    }

    private function documentAction(int $documentId, DocumentStatus $status, string $message): void
    {
        $admission = $this->admission();
        $this->authorize('review', $admission);

        $document = AdmissionDocument::query()->where('admission_id', $admission->id)->find($documentId);
        abort_if($document === null, 404);

        try {
            app(AdmissionReviewService::class)->setDocumentStatus($document, $status, $this->actor(), $this->documentRemarks[$documentId] ?? null);
            Toast::success($message, $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    private function admission(): Admission
    {
        return Admission::query()->with(['course.department', 'academicYear', 'documents.upload', 'documents.verifier', 'reviewer', 'student'])->findOrFail($this->admissionId);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $admission = $this->admission();
        $divisions = Division::query()
            ->with(['course:id,code', 'semester:id,number'])
            ->withCount(['students as seats_taken' => fn ($q) => $q->where('status', 'active')])
            ->where('course_id', $admission->course_id)->where('academic_year_id', $admission->academic_year_id)->where('is_active', true)
            ->orderBy('semester_id')->orderBy('name')->get()
            ->mapWithKeys(fn (Division $d): array => [$d->id => $d->label().' — '.($d->capacity - (int) $d->getAttribute('seats_taken')).' of '.$d->capacity.' seats free'])
            ->all();

        return view('livewire.admissions.review', [
            'admission' => $admission,
            'divisions' => $divisions,
            'allVerified' => $admission->documents->every(fn (AdmissionDocument $d) => $d->status === DocumentStatus::Verified),
            'statuses' => [AdmissionStatus::UnderReview, AdmissionStatus::DocumentsPending, AdmissionStatus::Waitlisted, AdmissionStatus::Rejected],
        ])->title('Application '.$admission->application_no);
    }
}
