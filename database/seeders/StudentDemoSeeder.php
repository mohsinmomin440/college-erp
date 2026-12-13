<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\EnrollmentStatus;
use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\RoleName;
use App\Enums\StudentCategory;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\Course;
use App\Models\Division;
use App\Models\NumberSequence;
use App\Models\Student;
use App\Models\Upload;
use App\Models\User;
use App\Services\Auth\PasswordService;
use App\Services\Core\NumberSequenceService;
use App\Services\Core\UploadService;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Non-production demo: 240 students across all 4 divisions (~60 per division)
 * with guardians and batch memberships (first student logs in as student@demo.test,
 * their primary guardian as parent@demo.test, password Password@123), plus 3
 * pending admission applications. Runs once via fast chunked inserts.
 */
class StudentDemoSeeder extends Seeder
{
    private const NAMES = ['Aarav Shah', 'Diya Patel', 'Vivaan Mehta', 'Ananya Desai', 'Kabir Joshi', 'Isha Trivedi', 'Reyansh Parmar', 'Myra Solanki'];

    /** @var list<string> */
    private const CITIES = ['Surat', 'Ahmedabad', 'Vadodara', 'Rajkot', 'Navsari', 'Bharuch', 'Anand'];

    public function run(PasswordService $passwords, NumberSequenceService $sequences): void
    {
        if (app()->isProduction() || Student::query()->exists()) {
            return;
        }

        $year = AcademicYear::query()->where('name', '2026-27')->first();
        $bca = Course::query()->where('code', 'BCA')->first();

        if ($year === null || $bca === null) {
            return;
        }

        $divisions = Division::query()
            ->with(['course:id,code', 'batches' => fn ($q) => $q->orderBy('name')])
            ->where('academic_year_id', $year->id)
            ->orderBy('course_id')
            ->orderBy('semester_id')
            ->orderBy('name')
            ->get();

        if ($divisions->isEmpty()) {
            return;
        }

        $studentRoleId = (int) Role::query()->where('name', RoleName::Student->value)->value('id');
        $parentRoleId = (int) Role::query()->where('name', RoleName::Parent->value)->value('id');

        if ($studentRoleId === 0 || $parentRoleId === 0) {
            return;
        }

        $faker = FakerFactory::create('en_IN');
        $faker->seed(202607);
        $now = now()->toDateTimeString();
        $padding = (int) config('erp.formats.sequence_padding', 4);
        $yearPrefix = $year->start_date->format('Y');
        $demoHash = Hash::make(DemoUserSeeder::PASSWORD);
        $unusableHash = Hash::make(Str::random(32));
        $userMorph = (new User)->getMorphClass();

        /** @var list<array<string, mixed>> $studentUserRows */
        $studentUserRows = [];
        /** @var list<array<string, mixed>> $parentUserRows */
        $parentUserRows = [];
        /** @var list<array<string, mixed>> $meta */
        $meta = [];
        /** @var array<string, int> $scopeCounters */
        $scopeCounters = [];

        $seq = 0;

        foreach ($divisions as $divIndex => $division) {
            $courseScope = $yearPrefix.strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $division->course->code));
            $scopeCounters[$courseScope] ??= $sequences->current('enrollment', $courseScope);
            $batches = $division->batches->values();

            for ($slot = 0; $slot < $division->capacity; $slot++) {
                $scopeCounters[$courseScope]++;
                $enrollmentNo = $courseScope.str_pad((string) $scopeCounters[$courseScope], $padding, '0', STR_PAD_LEFT);
                $isFirst = $seq === 0;

                $name = $divIndex === 0 && $slot < count(self::NAMES)
                    ? self::NAMES[$slot]
                    : $faker->firstName($slot % 2 === 0 ? 'male' : 'female').' '.$faker->lastName();

                $studentPhone = '90'.str_pad((string) ($seq + 1), 8, '0', STR_PAD_LEFT);
                $guardianPhone = '98'.str_pad((string) ($seq + 1), 8, '0', STR_PAD_LEFT);
                $guardianName = 'Parent of '.Str::before($name, ' ').' '.Str::after($name, ' ');
                $day = str_pad((string) (($seq % 27) + 1), 2, '0', STR_PAD_LEFT);
                $month = str_pad((string) (($seq % 9) + 1), 2, '0', STR_PAD_LEFT);

                $studentUserRows[] = [
                    'name' => $name,
                    'email' => $isFirst ? 'student@demo.test' : null,
                    'phone' => null,
                    'login_id' => $enrollmentNo,
                    'password' => $isFirst ? $demoHash : $unusableHash,
                    'status' => ($isFirst ? UserStatus::Active : UserStatus::Invited)->value,
                    'must_change_password' => 0,
                    'email_verified_at' => $isFirst ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $parentUserRows[] = [
                    'name' => $guardianName,
                    'email' => $isFirst ? 'parent@demo.test' : null,
                    'phone' => $guardianPhone,
                    'login_id' => $guardianPhone,
                    'password' => $isFirst ? $demoHash : $unusableHash,
                    'status' => ($isFirst ? UserStatus::Active : UserStatus::Invited)->value,
                    'must_change_password' => 0,
                    'email_verified_at' => $isFirst ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $targetBatchId = null;

                if ($batches->isNotEmpty()) {
                    $targetBatch = $slot < (int) ceil($division->capacity / 2)
                        ? $batches->first()
                        : ($batches->get(1) ?? $batches->first());
                    $targetBatchId = $targetBatch->id;
                }

                $meta[] = [
                    'seq' => $seq,
                    'enrollment_no' => $enrollmentNo,
                    'division_id' => $division->id,
                    'course_id' => $division->course_id,
                    'semester_id' => $division->semester_id,
                    'student_phone' => $studentPhone,
                    'dob' => '2007-'.$month.'-'.$day,
                    'gender' => ($slot % 2 === 0 ? Gender::Male : Gender::Female)->value,
                    'category' => [StudentCategory::General->value, StudentCategory::Obc->value, StudentCategory::Sc->value, StudentCategory::Ews->value][$seq % 4],
                    'blood_group' => ['A+', 'B+', 'O+', 'AB+'][$seq % 4],
                    'address_line' => ($seq + 10).', Station Road',
                    'city' => self::CITIES[$seq % count(self::CITIES)],
                    'pincode' => (string) (395001 + ($seq % 50)),
                    'guardian_name' => $guardianName,
                    'guardian_relation' => ($slot % 3 === 0 ? GuardianRelation::Mother : GuardianRelation::Father)->value,
                    'guardian_phone' => $guardianPhone,
                    'guardian_occupation' => ['Business', 'Service', 'Teaching', 'Agriculture'][$seq % 4],
                    'batch_id' => $targetBatchId,
                ];

                $seq++;
            }
        }

        DB::transaction(function () use (
            $year,
            $studentRoleId,
            $parentRoleId,
            $userMorph,
            $studentUserRows,
            $parentUserRows,
            $meta,
            $scopeCounters,
            $now,
        ): void {
            $enrollmentNos = array_column($meta, 'enrollment_no');
            $guardianPhones = array_column($meta, 'guardian_phone');

            foreach (array_chunk($studentUserRows, 250) as $chunk) {
                DB::table('users')->insert($chunk);
            }

            foreach (array_chunk($parentUserRows, 250) as $chunk) {
                DB::table('users')->insert($chunk);
            }

            /** @var array<string, int> $studentUserIdsByLogin */
            $studentUserIdsByLogin = DB::table('users')
                ->whereIn('login_id', $enrollmentNos)
                ->pluck('id', 'login_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            /** @var array<string, int> $parentUserIdsByLogin */
            $parentUserIdsByLogin = DB::table('users')
                ->whereIn('login_id', $guardianPhones)
                ->pluck('id', 'login_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $roleRows = [];
            $guardianRows = [];
            $studentRows = [];

            foreach ($meta as $row) {
                $stuUserId = $studentUserIdsByLogin[$row['enrollment_no']];
                $parUserId = $parentUserIdsByLogin[$row['guardian_phone']];

                $roleRows[] = ['role_id' => $studentRoleId, 'model_type' => $userMorph, 'model_id' => $stuUserId];
                $roleRows[] = ['role_id' => $parentRoleId, 'model_type' => $userMorph, 'model_id' => $parUserId];

                $guardianRows[] = [
                    'user_id' => $parUserId,
                    'name' => $row['guardian_name'],
                    'relation' => $row['guardian_relation'],
                    'phone' => $row['guardian_phone'],
                    'email' => null,
                    'occupation' => $row['guardian_occupation'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $studentRows[] = [
                    'user_id' => $stuUserId,
                    'enrollment_no' => $row['enrollment_no'],
                    'admission_id' => null,
                    'course_id' => $row['course_id'],
                    'current_semester_id' => $row['semester_id'],
                    'division_id' => $row['division_id'],
                    'academic_year_id' => $year->id,
                    'phone' => $row['student_phone'],
                    'dob' => $row['dob'],
                    'gender' => $row['gender'],
                    'category' => $row['category'],
                    'blood_group' => $row['blood_group'],
                    'address_line' => $row['address_line'],
                    'city' => $row['city'],
                    'state' => 'Gujarat',
                    'pincode' => $row['pincode'],
                    'photo_upload_id' => null,
                    'status' => StudentStatus::Active->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($roleRows, 500) as $chunk) {
                DB::table('model_has_roles')->insert($chunk);
            }

            foreach (array_chunk($guardianRows, 250) as $chunk) {
                DB::table('guardians')->insert($chunk);
            }

            foreach (array_chunk($studentRows, 250) as $chunk) {
                DB::table('students')->insert($chunk);
            }

            /** @var array<string, int> $studentIdsByEnrollment */
            $studentIdsByEnrollment = DB::table('students')
                ->whereIn('enrollment_no', $enrollmentNos)
                ->pluck('id', 'enrollment_no')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            /** @var array<string, int> $guardianIdsByPhone */
            $guardianIdsByPhone = DB::table('guardians')
                ->whereIn('phone', $guardianPhones)
                ->pluck('id', 'phone')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $guardianStudentRows = [];
            $enrollmentRows = [];
            $batchRows = [];

            foreach ($meta as $row) {
                $studentId = $studentIdsByEnrollment[$row['enrollment_no']];
                $guardianId = $guardianIdsByPhone[$row['guardian_phone']];

                $guardianStudentRows[] = [
                    'guardian_id' => $guardianId,
                    'student_id' => $studentId,
                    'is_primary' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $enrollmentRows[] = [
                    'student_id' => $studentId,
                    'academic_year_id' => $year->id,
                    'semester_id' => $row['semester_id'],
                    'division_id' => $row['division_id'],
                    'status' => EnrollmentStatus::Active->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if ($row['batch_id'] !== null) {
                    $batchRows[] = [
                        'batch_id' => $row['batch_id'],
                        'student_id' => $studentId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($guardianStudentRows, 500) as $chunk) {
                DB::table('guardian_student')->insert($chunk);
            }

            foreach (array_chunk($enrollmentRows, 500) as $chunk) {
                DB::table('student_enrollments')->insert($chunk);
            }

            foreach (array_chunk($batchRows, 500) as $chunk) {
                DB::table('student_batches')->insert($chunk);
            }

            foreach ($scopeCounters as $scope => $lastNumber) {
                NumberSequence::query()->updateOrCreate(
                    ['key' => 'enrollment', 'scope' => $scope],
                    ['last_number' => $lastNumber],
                );
            }
        });

        foreach (['student@demo.test', 'parent@demo.test'] as $email) {
            if (($demoUser = User::query()->where('email', $email)->first()) !== null) {
                $passwords->remember($demoUser);
            }
        }

        $this->applications($year, $bca, $sequences);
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
