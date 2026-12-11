<?php

declare(strict_types=1);

use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Livewire\Admissions\ApplyForm;
use App\Models\Admission;
use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
    RateLimiter::clear('admission-apply:127.0.0.1');
    $this->setup = admissionSetup();
});

function filledApplyForm(object $setup, array $overrides = [])
{
    $values = [
        'course_id' => (string) $setup->course->id, 'name' => 'Riya Patel', 'email' => 'riya@example.com', 'phone' => '9876543210',
        'dob' => '2007-04-12', 'gender' => 'female', 'category' => 'obc', 'blood_group' => 'B+',
        'address_line' => '7, Lake View', 'city' => 'Surat', 'state' => 'Gujarat', 'pincode' => '395007',
        'previous_school' => 'Navyug School', 'previous_marks' => '82.50',
        'guardian_name' => 'Mahesh Patel', 'guardian_relation' => 'father', 'guardian_phone' => '9876500099',
        'documents.photo' => UploadedFile::fake()->image('photo.jpg'),
        'documents.marksheet' => UploadedFile::fake()->create('marks.pdf', 200, 'application/pdf'),
        ...$overrides,
    ];

    $component = Livewire::test(ApplyForm::class);
    foreach ($values as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

it('shows the public form without login', function (): void {
    $this->get(route('admissions.apply'))->assertOk()->assertSee('Submit application')->assertSee('2026-27');
});

it('stores an application with its documents and shows the number', function (): void {
    filledApplyForm($this->setup)->call('submit')->assertHasNoErrors()->assertSet('applicationNo', 'APP-2026-0001')->assertSee('APP-2026-0001');

    $admission = Admission::query()->with('documents.upload')->sole();
    expect($admission->status)->toBe(AdmissionStatus::Submitted)
        ->and($admission->phone)->toBe('9876543210')
        ->and($admission->documents)->toHaveCount(2)
        ->and($admission->documents->every(fn ($d) => $d->status === DocumentStatus::Pending))->toBeTrue();

    foreach ($admission->documents as $document) {
        Storage::disk('local')->assertExists($document->upload->path);
        expect($document->upload->path)->not->toContain('marks'); // stored under a random name
    }
});

it('validates the form and required documents', function (): void {
    filledApplyForm($this->setup, ['email' => 'not-an-email', 'pincode' => '12', 'previous_marks' => '120', 'documents.marksheet' => null])
        ->call('submit')
        ->assertHasErrors(['email', 'pincode', 'previous_marks', 'documents.marksheet']);

    expect(Admission::query()->count())->toBe(0);
});

it('rejects disallowed file types', function (): void {
    filledApplyForm($this->setup, ['documents.photo' => UploadedFile::fake()->create('photo.exe', 10)])
        ->call('submit')->assertHasErrors(['documents.photo']);
});

it('refuses a second open application with the same email or phone', function (): void {
    filledApplyForm($this->setup)->call('submit')->assertHasNoErrors();
    filledApplyForm($this->setup, ['email' => 'other@example.com'])->call('submit')->assertHasErrors(['form']);

    expect(Admission::query()->count())->toBe(1)
        ->and(Upload::query()->count())->toBe(2);
});

it('silently drops honeypot submissions', function (): void {
    filledApplyForm($this->setup, ['website' => 'http://spam.example'])->call('submit')->assertSet('applicationNo', 'APP-RECEIVED');

    expect(Admission::query()->count())->toBe(0);
});

it('limits submissions per connection', function (): void {
    for ($i = 0; $i < ApplyForm::MAX_PER_HOUR; $i++) {
        RateLimiter::hit('admission-apply:127.0.0.1', 3600);
    }

    filledApplyForm($this->setup)->call('submit')->assertHasErrors(['form']);
    expect(Admission::query()->count())->toBe(0);
});

it('is closed when no academic year is open', function (): void {
    $this->setup->year->update(['is_active' => false]);

    $this->get(route('admissions.apply'))->assertOk()->assertSee('Admissions are closed');
});
