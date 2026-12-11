<?php

declare(strict_types=1);

use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Enums\RoleName;
use App\Exceptions\Domain\AdmissionException;
use App\Livewire\Admissions\AdmissionIndex;
use App\Livewire\Admissions\AdmissionReview;
use App\Models\Student;
use App\Services\Students\AdmissionReviewService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    Notification::fake();
    $this->setup = admissionSetup();
    $this->admin = userWithRole(RoleName::Admin);
});

it('lists applications for admins only', function (): void {
    $admission = applicationFor($this->setup, ['name' => 'Kavya Shah']);

    $this->actingAs($this->admin)->get(route('admissions.index'))->assertOk();
    Livewire::actingAs($this->admin)->test(AdmissionIndex::class)->assertSee('Kavya Shah')->assertSee($admission->application_no);

    foreach ([RoleName::Hod, RoleName::Faculty, RoleName::Accountant, RoleName::Student, RoleName::Parent] as $role) {
        $this->actingAs(userWithRole($role))->get(route('admissions.index'))->assertForbidden();
        $this->get(route('admissions.show', $admission))->assertForbidden();
    }
});

it('verifies and rejects documents and moves a submitted application under review', function (): void {
    $admission = applicationFor($this->setup, documents: DocumentStatus::Pending);
    [$photo, $marks] = $admission->documents()->orderBy('id')->get()->all();

    Livewire::actingAs($this->admin)->test(AdmissionReview::class, ['admission' => $admission])
        ->call('verifyDocument', $photo->id)
        ->set("documentRemarks.{$marks->id}", 'Blurred scan')
        ->call('rejectDocument', $marks->id);

    expect($photo->fresh()->status)->toBe(DocumentStatus::Verified)
        ->and($photo->fresh()->verified_by)->toBe($this->admin->id)
        ->and($marks->fresh()->status)->toBe(DocumentStatus::Rejected)
        ->and($marks->fresh()->remarks)->toBe('Blurred scan')
        ->and($admission->fresh()->status)->toBe(AdmissionStatus::UnderReview);
});

it('needs a reason to reject a document or an application', function (): void {
    $admission = applicationFor($this->setup, documents: DocumentStatus::Pending);
    $service = app(AdmissionReviewService::class);

    expect(fn () => $service->setDocumentStatus($admission->documents()->first(), DocumentStatus::Rejected, $this->admin))->toThrow(AdmissionException::class)
        ->and(fn () => $service->moveTo($admission, AdmissionStatus::Rejected, $this->admin))->toThrow(AdmissionException::class);

    $service->moveTo($admission, AdmissionStatus::Rejected, $this->admin, 'Marks below cut-off');
    expect($admission->fresh()->status)->toBe(AdmissionStatus::Rejected)
        ->and(fn () => $service->moveTo($admission->fresh(), AdmissionStatus::UnderReview, $this->admin))->toThrow(AdmissionException::class);
});

it('approves from the review page and opens the student profile', function (): void {
    $admission = applicationFor($this->setup);

    Livewire::actingAs($this->admin)->test(AdmissionReview::class, ['admission' => $admission])
        ->set('division_id', (string) $this->setup->division->id)
        ->call('approve')
        ->assertHasNoErrors()
        ->assertRedirect(route('students.show', Student::query()->sole()));
});

it('validates the division on approval and shows domain errors as a toast', function (): void {
    $pending = applicationFor($this->setup, documents: DocumentStatus::Pending);

    Livewire::actingAs($this->admin)->test(AdmissionReview::class, ['admission' => $pending])
        ->call('approve')->assertHasErrors(['division_id' => 'required'])
        ->set('division_id', (string) $this->setup->division->id)
        ->call('approve')->assertDispatched('toast', type: 'error');

    expect(Student::query()->count())->toBe(0);
});

it('streams documents only to admins', function (): void {
    Storage::fake('local');
    $admission = applicationFor($this->setup);
    $document = $admission->documents()->with('upload')->first();
    Storage::disk('local')->put($document->upload->path, 'png-bytes');

    $this->actingAs($this->admin)->get(route('admissions.documents.show', [$admission, $document]))
        ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs(userWithRole(RoleName::Faculty))->get(route('admissions.documents.show', [$admission, $document]))->assertForbidden();

    $other = applicationFor($this->setup);
    $this->actingAs($this->admin)->get(route('admissions.documents.show', [$other, $document]))->assertNotFound();
});
