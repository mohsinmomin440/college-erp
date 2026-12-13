<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\ResultStatus;
use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Models\CertificateRequest;
use App\Models\Result;
use App\Models\Student;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Certificates (/certificates):
 * - Student / Parent: view own/children's requests, download issued PDFs, request new
 * - Admin: approve (TC no-dues + leaving date), reject, issue, reissue DUPLICATE, download
 */
final class CertificateIndex extends Component
{
    public const REQUEST_MODAL = 'request-certificate';

    public const APPROVE_MODAL = 'approve-certificate';

    public const REJECT_MODAL = 'reject-certificate';

    #[Url]
    public string $status = '';

    #[Url]
    public string $student = '';

    // Request form (Student/Parent)
    public string $request_student_id = '';

    public string $type = CertificateType::Bonafide->value;

    public string $purpose = '';

    public string $result_id = '';

    // Decide modals (Admin)
    #[Locked]
    public ?int $activeId = null;

    public string $leaving_date = '';

    public string $decision_remarks = '';

    public function mount(): void
    {
        abort_unless($this->actor()->canAny(['certificates.approve', 'certificates.request']), 403);
        $own = $this->ownStudents();

        if ($own->isNotEmpty()) {
            $this->request_student_id = (string) $own->first()->id;
        }
    }

    public function startRequest(): void
    {
        abort_unless($this->actor()->can('certificates.request'), 403);
        $this->resetValidation();
        $this->type = CertificateType::Bonafide->value;
        $this->purpose = '';
        $this->result_id = '';
        $this->dispatch('open-modal', name: self::REQUEST_MODAL);
    }

    public function submitRequest(CertificateService $certificates): void
    {
        abort_unless($this->actor()->can('certificates.request'), 403);
        $validated = $this->validate([
            'request_student_id' => ['required', 'integer', Rule::exists('students', 'id')],
            'type' => ['required', Rule::enum(CertificateType::class)],
            'purpose' => ['required', 'string', 'min:3', 'max:500'],
            'result_id' => ['nullable', 'integer', Rule::exists('results', 'id')],
        ]);

        $student = Student::query()->findOrFail((int) $validated['request_student_id']);
        $this->authorize('requestFor', [CertificateRequest::class, $student]);

        try {
            $certificates->request(
                $student,
                CertificateType::from($validated['type']),
                $validated['purpose'],
                $this->actor(),
                $validated['result_id'] !== null && $validated['result_id'] !== '' ? (int) $validated['result_id'] : null,
            );
        } catch (DomainException $e) {
            $this->addError('purpose', $e->getMessage());

            return;
        }

        $this->dispatch('close-modal', name: self::REQUEST_MODAL);
        Toast::success(__('Certificate request submitted.'), $this);
    }

    public function startApprove(int $id): void
    {
        $req = CertificateRequest::query()->findOrFail($id);
        $this->authorize('decide', $req);
        $this->activeId = $req->id;
        $this->leaving_date = today()->toDateString();
        $this->decision_remarks = '';
        $this->resetValidation(['leaving_date', 'decision_remarks']);
        $this->dispatch('open-modal', name: self::APPROVE_MODAL);
    }

    public function confirmApprove(CertificateService $certificates): void
    {
        $req = CertificateRequest::query()->findOrFail((int) $this->activeId);
        $this->authorize('decide', $req);

        $rules = ['decision_remarks' => ['nullable', 'string', 'max:500']];

        if ($req->type === CertificateType::Tc) {
            $rules['leaving_date'] = ['required', 'date'];
        }

        $this->validate($rules);

        try {
            $certificates->approve(
                $req,
                $this->actor(),
                $req->type === CertificateType::Tc ? Carbon::parse($this->leaving_date) : null,
                $this->decision_remarks,
            );
        } catch (DomainException $e) {
            $this->addError($req->type === CertificateType::Tc ? 'leaving_date' : 'decision_remarks', $e->getMessage());

            return;
        }

        $this->activeId = null;
        $this->dispatch('close-modal', name: self::APPROVE_MODAL);
        Toast::success(__('Certificate request approved.'), $this);
    }

    public function startReject(int $id): void
    {
        $req = CertificateRequest::query()->findOrFail($id);
        $this->authorize('decide', $req);
        $this->activeId = $req->id;
        $this->decision_remarks = '';
        $this->resetValidation('decision_remarks');
        $this->dispatch('open-modal', name: self::REJECT_MODAL);
    }

    public function confirmReject(CertificateService $certificates): void
    {
        $req = CertificateRequest::query()->findOrFail((int) $this->activeId);
        $this->authorize('decide', $req);
        $this->validate(['decision_remarks' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $certificates->reject($req, $this->decision_remarks, $this->actor());
        } catch (DomainException $e) {
            $this->addError('decision_remarks', $e->getMessage());

            return;
        }

        $this->activeId = null;
        $this->dispatch('close-modal', name: self::REJECT_MODAL);
        Toast::success(__('Certificate request rejected.'), $this);
    }

    public function issueCertificate(int $id, CertificateService $certificates): void
    {
        $req = CertificateRequest::query()->findOrFail($id);
        $this->authorize('decide', $req);

        try {
            $issued = $certificates->issue($req, $this->actor());
            Toast::success(__('Issued :no.', ['no' => $issued->certificate_no]), $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function reissueCertificate(int $id, CertificateService $certificates): void
    {
        $req = CertificateRequest::query()->findOrFail($id);
        $this->authorize('decide', $req);

        try {
            $reissued = $certificates->reissue($req, $this->actor());
            Toast::success(__('Reissued :no (Copy #:copy).', ['no' => $reissued->certificate_no, 'copy' => $reissued->copy_no]), $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    /** @return Collection<int, Student> */
    private function ownStudents(): Collection
    {
        $user = $this->actor();

        if (! $user->can('certificates.request')) {
            return collect();
        }

        return Student::query()
            ->with('user:id,name')
            ->where(function ($q) use ($user): void {
                if ($user->hasRole(RoleName::Student->value)) {
                    $q->orWhere('user_id', $user->id);
                }

                if ($user->hasRole(RoleName::Parent->value)) {
                    $q->orWhereHas('guardians', fn ($g) => $g->where('guardians.user_id', $user->id));
                }
            })
            ->orderBy('enrollment_no')
            ->get();
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $actor = $this->actor();
        $filterStatus = CertificateStatus::tryFrom($this->status);
        $ownStudents = $this->ownStudents();
        $canRequest = $actor->can('certificates.request') && $ownStudents->isNotEmpty();
        $canApprove = $actor->can('certificates.approve');

        $requests = CertificateRequest::query()
            ->visibleTo($actor)
            ->with(['student.user:id,name', 'student.course:id,code', 'decider:id,name', 'result.exam:id,name', 'result.semester:id,name'])
            ->when($filterStatus !== null, fn ($q) => $q->where('status', $filterStatus))
            ->when($this->student !== '' && ctype_digit($this->student), fn ($q) => $q->where('student_id', (int) $this->student))
            ->latest('id')
            ->get();

        $publishedResults = [];

        if ($canRequest && $this->request_student_id !== '') {
            $publishedResults = Result::query()
                ->with(['exam:id,name', 'semester:id,name'])
                ->where('student_id', (int) $this->request_student_id)
                ->whereNotNull('published_at')
                ->where('result_status', '!=', ResultStatus::Withheld->value)
                ->orderByDesc('published_at')
                ->get()
                ->mapWithKeys(fn (Result $r): array => [$r->id => $r->exam->name.' ('.$r->semester->name.')'])
                ->all();
        }

        $activeCert = $this->activeId !== null ? $requests->firstWhere('id', $this->activeId) : null;

        return view('livewire.exams.certificates', [
            'requests' => $requests,
            'statuses' => CertificateStatus::options(),
            'types' => CertificateType::options(),
            'ownStudents' => $ownStudents,
            'publishedResults' => $publishedResults,
            'canRequest' => $canRequest,
            'canApprove' => $canApprove,
            'activeCert' => $activeCert,
        ])->title(__('Certificates'));
    }
}
