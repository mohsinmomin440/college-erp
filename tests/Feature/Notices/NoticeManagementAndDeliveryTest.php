<?php

declare(strict_types=1);

use App\Enums\AudienceType;
use App\Enums\RoleName;
use App\Exceptions\Domain\NoticeException;
use App\Jobs\PublishNoticesJob;
use App\Livewire\Notices\NoticeBoard;
use App\Livewire\Notices\NoticeManage;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Notice;
use App\Models\NoticeRead;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Notifications\NoticePostedNotification;
use App\Services\Notices\NoticeService;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => seedRoles());

it('restricts HOD to own department and Faculty to allocated divisions in service and Livewire', function () {
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $csDept = Department::factory()->create(['code' => 'CS']);
    $comDept = Department::factory()->create(['code' => 'COM']);
    $bca = Course::factory()->withSemesters()->create(['department_id' => $csDept->id, 'code' => 'BCA']);
    $bcom = Course::factory()->withSemesters()->create(['department_id' => $comDept->id, 'code' => 'BCOM']);

    $divCs = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $bca->semesters()->first()->id, 'academic_year_id' => $year->id, 'name' => 'A']);
    $divOtherCs = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $bca->semesters()->first()->id, 'academic_year_id' => $year->id, 'name' => 'B']);
    $divCom = Division::factory()->create(['course_id' => $bcom->id, 'semester_id' => $bcom->semesters()->first()->id, 'academic_year_id' => $year->id, 'name' => 'A']);

    $hod = hodOf($csDept);
    $faculty = facultyIn($csDept);
    $subject = Subject::factory()->create(['course_id' => $bca->id, 'semester_id' => $bca->semesters()->first()->id]);
    SubjectAllocation::factory()->create(['academic_year_id' => $year->id, 'subject_id' => $subject->id, 'division_id' => $divCs->id, 'faculty_id' => $faculty->faculty->id]);

    $service = app(NoticeService::class);

    // HOD cannot post All or other department
    expect(fn () => $service->create(['title' => 'T', 'body' => 'B', 'audience_type' => 'all', 'audience_ids' => []], $hod))
        ->toThrow(NoticeException::class)
        ->and(fn () => $service->create(['title' => 'T', 'body' => 'B', 'audience_type' => 'department', 'audience_ids' => [$comDept->id]], $hod))
        ->toThrow(NoticeException::class);

    // HOD Livewire 403 when trying All or other department
    Livewire::actingAs($hod)->test(NoticeManage::class)
        ->set('form.title', 'Bad notice')
        ->set('form.body', 'Body')
        ->set('form.audience_type', AudienceType::All->value)
        ->set('form.audience_ids', [])
        ->call('save')
        ->assertForbidden();

    Livewire::actingAs($hod)->test(NoticeManage::class)
        ->set('form.title', 'Other dept')
        ->set('form.body', 'Body')
        ->set('form.audience_type', AudienceType::Department->value)
        ->set('form.audience_ids', [(string) $comDept->id])
        ->call('save')
        ->assertForbidden();

    // HOD succeeds for own department
    $okHod = $service->create(['title' => 'CS Meet', 'body' => 'Details', 'audience_type' => 'department', 'audience_ids' => [$csDept->id]], $hod);
    expect($okHod->audience_ids)->toBe([$csDept->id]);

    // Faculty cannot post to Department or unallocated division
    expect(fn () => $service->create(['title' => 'T', 'body' => 'B', 'audience_type' => 'department', 'audience_ids' => [$csDept->id]], $faculty))
        ->toThrow(NoticeException::class)
        ->and(fn () => $service->create(['title' => 'T', 'body' => 'B', 'audience_type' => 'division', 'audience_ids' => [$divOtherCs->id]], $faculty))
        ->toThrow(NoticeException::class);

    Livewire::actingAs($faculty)->test(NoticeManage::class)
        ->set('form.title', 'Wrong div')
        ->set('form.body', 'Body')
        ->set('form.audience_type', AudienceType::Division->value)
        ->set('form.audience_ids', [(string) $divCom->id])
        ->call('save')
        ->assertForbidden();

    // Faculty succeeds for own allocated division
    $okFaculty = $service->create(['title' => 'Lab Note', 'body' => 'Bring record', 'audience_type' => 'division', 'audience_ids' => [$divCs->id]], $faculty);
    expect($okFaculty->audience_ids)->toBe([$divCs->id]);
});

it('hides scheduled and expired notices and dispatches notifications exactly once across repeated job runs', function () {
    Notification::fake();

    $admin = userWithRole(RoleName::Admin);
    $student = Student::factory()->create();
    $service = app(NoticeService::class);

    // Scheduled for tomorrow
    $scheduled = $service->create([
        'title' => 'Future Notice',
        'body' => 'Tomorrow',
        'audience_type' => AudienceType::All->value,
        'audience_ids' => [],
        'publish_at' => now()->addDay()->toDateTimeString(),
    ], $admin);

    expect(Notice::query()->live()->visibleTo($student->user)->whereKey($scheduled->id)->exists())->toBeFalse();
    $this->actingAs($student->user)->get(route('notices.show', $scheduled))->assertForbidden();

    Notification::assertNothingSent();

    // Travel past publish_at and run PublishNoticesJob 3x -> only 1 notification per user
    $this->travel(25)->hours();
    (new PublishNoticesJob)->handle();
    (new PublishNoticesJob)->handle();
    (new PublishNoticesJob)->handle();

    Notification::assertSentToTimes($student->user, NoticePostedNotification::class, 1);
    expect(Notice::query()->live()->visibleTo($student->user)->whereKey($scheduled->id)->exists())->toBeTrue();

    // Immediate notice created via service notifies once and job rerun does not double send
    $immediate = $service->create([
        'title' => 'Immediate Notice',
        'body' => 'Now',
        'audience_type' => AudienceType::All->value,
        'audience_ids' => [],
        'publish_at' => now()->toDateTimeString(),
    ], $admin);
    (new PublishNoticesJob)->handle();
    (new PublishNoticesJob)->handle();

    Notification::assertSentToTimes($student->user, NoticePostedNotification::class, 2);

    // Expired notice hidden
    $expired = $service->create([
        'title' => 'Short Notice',
        'body' => 'Brief',
        'audience_type' => AudienceType::All->value,
        'audience_ids' => [],
        'publish_at' => now()->toDateTimeString(),
        'expires_at' => now()->addHour()->toDateTimeString(),
    ], $admin);

    $this->travel(2)->hours();
    expect(Notice::query()->live()->visibleTo($student->user)->whereKey($expired->id)->exists())->toBeFalse();
    $this->actingAs($student->user)->get(route('notices.show', $expired))->assertForbidden();
});

it('tracks notice reads idempotently and updates unread count', function () {
    $admin = userWithRole(RoleName::Admin);
    $student = Student::factory()->create();
    $notice1 = Notice::factory()->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id]);
    $notice2 = Notice::factory()->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id]);

    $this->actingAs($student->user);

    // Opening notice1 twice creates only one notice_reads row
    $this->get(route('notices.show', $notice1))->assertOk();
    $this->get(route('notices.show', $notice1))->assertOk();

    expect(NoticeRead::query()->where('notice_id', $notice1->id)->where('user_id', $student->user->id)->count())->toBe(1);

    Livewire::actingAs($student->user)->test(NoticeBoard::class)
        ->assertViewHas('unreadCount', 1)
        ->call('markAllRead')
        ->assertViewHas('unreadCount', 0);

    expect(NoticeRead::query()->where('notice_id', $notice2->id)->where('user_id', $student->user->id)->exists())->toBeTrue();
});

it('blocks audience edits after publish, validates expiry, and logs publish and delete in audit', function () {
    $admin = userWithRole(RoleName::Admin);
    $service = app(NoticeService::class);

    expect(fn () => $service->create([
        'title' => 'Bad Dates',
        'body' => 'Text',
        'audience_type' => 'all',
        'audience_ids' => [],
        'publish_at' => now()->addDay()->toDateTimeString(),
        'expires_at' => now()->toDateTimeString(),
    ], $admin))->toThrow(NoticeException::class);

    $notice = $service->create([
        'title' => 'Live Notice',
        'body' => 'Body',
        'audience_type' => 'all',
        'audience_ids' => [],
        'publish_at' => now()->toDateTimeString(),
    ], $admin);

    expect(fn () => $service->update($notice, [
        'title' => 'Live Notice',
        'body' => 'Body',
        'audience_type' => 'role',
        'audience_ids' => [RoleName::Student->value],
    ], $admin))->toThrow(NoticeException::class);

    $service->delete($notice, $admin);

    expect(Notice::query()->find($notice->id))->toBeNull()
        ->and(Activity::query()->where('log_name', 'audit')->where('subject_type', Notice::class)->where('subject_id', $notice->id)->pluck('event')->all())
        ->toContain('created', 'published', 'deleted');
});

it('allows attachment download only within audience and rejects outside users with 403', function () {
    Storage::fake('local');

    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $dept = Department::factory()->create();
    $course = Course::factory()->withSemesters()->create(['department_id' => $dept->id]);
    $sem = $course->semesters()->firstOrFail();
    $divA = Division::factory()->create(['course_id' => $course->id, 'semester_id' => $sem->id, 'academic_year_id' => $year->id, 'name' => 'A']);
    $divB = Division::factory()->create(['course_id' => $course->id, 'semester_id' => $sem->id, 'academic_year_id' => $year->id, 'name' => 'B']);

    $studentA = Student::factory()->create(['division_id' => $divA->id, 'course_id' => $course->id, 'current_semester_id' => $sem->id, 'academic_year_id' => $year->id]);
    $studentB = Student::factory()->create(['division_id' => $divB->id, 'course_id' => $course->id, 'current_semester_id' => $sem->id, 'academic_year_id' => $year->id]);
    $admin = userWithRole(RoleName::Admin);

    $file = UploadedFile::fake()->create('circular.pdf', 120, 'application/pdf');
    $notice = app(NoticeService::class)->create([
        'title' => 'Div A Circular',
        'body' => 'Read attached PDF.',
        'audience_type' => AudienceType::Division->value,
        'audience_ids' => [$divA->id],
    ], $admin, $file);

    $this->actingAs($studentA->user)->get(route('notices.attachment', $notice))->assertOk();
    $this->actingAs($studentB->user)->get(route('notices.attachment', $notice))->assertForbidden();
});

it('chunks recipients and skips inactive users in NotificationDispatcher', function () {
    Notification::fake();

    $activeUsers = User::factory()->count(3)->create();
    $inactiveUser = User::factory()->inactive()->create();
    $notice = Notice::factory()->create();

    app(NotificationDispatcher::class)->send(
        User::query()->whereIn('id', [...$activeUsers->pluck('id')->all(), $inactiveUser->id]),
        new NoticePostedNotification($notice),
        'notices',
    );

    foreach ($activeUsers as $u) {
        Notification::assertSentTo($u, NoticePostedNotification::class);
    }

    Notification::assertNotSentTo($inactiveUser, NoticePostedNotification::class);
});
