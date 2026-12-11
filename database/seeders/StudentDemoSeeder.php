<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\UserStatus;
use App\Events\StudentAdmitted;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\Course;
use App\Models\Division;
use App\Models\Student;
use App\Models\Upload;
use App\Models\User;
use App\Services\Auth\PasswordService;
use App\Services\Core\NumberSequenceService;
use App\Services\Core\UploadService;
use App\Services\Students\StudentProvisioningService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Non-production demo: 8 students in BCA Sem 1 · A (the first one can log in
 * as student@demo.test, their parent as parent@demo.test, password
 * Password@123) and 3 applications waiting for review. Runs once.
 */
class StudentDemoSeeder extends Seeder
{
    private const NAMES = ['Aarav Shah', 'Diya Patel', 'Vivaan Mehta', 'Ananya Desai', 'Kabir Joshi', 'Isha Trivedi', 'Reyansh Parmar', 'Myra Solanki'];

    public function run(StudentProvisioningService $provisioning, PasswordService $passwords, NumberSequenceService $sequences): void
    {
        if (app()->isProduction() || Student::query()->exists()) {
            return;
        }

        $year = AcademicYear::query()->where('name', '2026-27')->first();
        $bca = Course::query()->where('code', 'BCA')->first();
        $division = $bca === null || $year === null ? null : Division::query()
            ->where('course_id', $bca->id)->where('academic_year_id', $year->id)->where('name', 'A')
            ->whereHas('semester', fn ($q) => $q->where('number', 1))->first();

        if ($division === null) {
            return;
        }

        Event::fakeFor(function () use ($provisioning, $division): void {
            foreach (self::NAMES as $i => $name) {
                $provisioning->provision(
                    StudentData::fromArray(['name' => $name, 'phone' => '90990000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'dob' => '2007-0'.(($i % 9) + 1).'-1'.$i,
                        'gender' => $i % 2 === 0 ? 'male' : 'female', 'category' => ['general', 'obc', 'sc', 'ews'][$i % 4], 'blood_group' => 'B+',
                        'address_line' => ($i + 10).', Ring Road', 'city' => 'Surat', 'state' => 'Gujarat', 'pincode' => '395001']),
                    GuardianData::fromArray(['guardian_name' => 'Parent of '.Str::before($name, ' '), 'guardian_relation' => 'father',
                        'guardian_phone' => '98980000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'guardian_occupation' => 'Business']),
                    $division,
                );
            }
        }, [StudentAdmitted::class]);

        $first = Student::query()->with('user', 'guardians.user')->orderBy('enrollment_no')->firstOrFail();
        $this->activate($first->user, 'student@demo.test', $passwords);

        if (($parent = $first->guardians->first()?->user) !== null) {
            $this->activate($parent, 'parent@demo.test', $passwords);
        }

        $this->applications($year, $bca, $sequences);
    }

    private function activate(User $user, string $email, PasswordService $passwords): void
    {
        $user->forceFill(['email' => $email, 'password' => DemoUserSeeder::PASSWORD, 'status' => UserStatus::Active, 'email_verified_at' => now()])->save();
        $passwords->remember($user);
    }

    private function applications(AcademicYear $year, Course $bca, NumberSequenceService $sequences): void
    {
        // A 1×1 PNG stands in for the uploaded photo and marksheet.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

        foreach (['Krish Rana', 'Sara Vora', 'Dev Bhatt'] as $i => $name) {
            $admission = Admission::query()->create([
                'application_no' => $sequences->nextFormatted('admission', 'APP-2026'),
                'academic_year_id' => $year->id, 'course_id' => $bca->id,
                'name' => $name, 'email' => Str::slug($name, '.').'@example.com', 'phone' => '91110000'.$i.'1',
                'dob' => '2007-08-0'.($i + 1), 'gender' => $i === 1 ? 'female' : 'male', 'category' => 'general',
                'address_line' => 'Station Road', 'city' => 'Navsari', 'state' => 'Gujarat', 'pincode' => '396445',
                'previous_school' => 'Sarvajanik School', 'previous_marks' => (string) (70 + $i * 6),
                'guardian_name' => 'Guardian of '.Str::before($name, ' '), 'guardian_relation' => 'mother', 'guardian_phone' => '92220000'.$i.'2',
                'status' => AdmissionStatus::Submitted,
            ]);

            foreach ([DocumentType::Photo, DocumentType::Marksheet] as $type) {
                $path = 'admissions/'.$admission->id.'/'.Str::random(40).'.png';
                Storage::disk(UploadService::DISK)->put($path, (string) $png);
                $upload = Upload::query()->create(['disk' => UploadService::DISK, 'path' => $path, 'original_name' => $type->value.'.png',
                    'mime' => 'image/png', 'size' => strlen((string) $png), 'uploadable_type' => $admission->getMorphClass(), 'uploadable_id' => $admission->id]);
                AdmissionDocument::query()->create(['admission_id' => $admission->id, 'type' => $type, 'upload_id' => $upload->id, 'status' => DocumentStatus::Pending]);
            }
        }
    }
}
